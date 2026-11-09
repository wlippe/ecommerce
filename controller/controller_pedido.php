<?php

namespace Controller;

use Model\ModelAuditoria;
use Model\ModelCotacao;
use Model\ModelDevolucao;
use Model\ModelEstoque;
use Model\ModelHistorico;
use Model\ModelItem;
use Model\ModelNotificacao;
use Model\ModelPagina;
use Model\ModelPedido;
use Model\ModelReserva;
use Model\ModelTransportadora;
use Persistencia\PersistenciaSacola;
use Persistencia\PersistenciaConta;
use Persistencia\PersistenciaDevolucao;
use Persistencia\PersistenciaEstoque;
use Persistencia\PersistenciaHistorico;
use Persistencia\PersistenciaItem;
use Persistencia\PersistenciaNotificacao;
use Persistencia\PersistenciaPagina;
use Persistencia\PersistenciaPedido;
use Persistencia\PersistenciaRecebimento;
use Persistencia\PersistenciaReserva;
use Persistencia\PersistenciaVariacao;
use Throwable;
use Utils\Ambiente;
use Utils\Conexao;
use Utils\Csv;
use Utils\DateUtils;
use Utils\Dinheiro;
use Utils\HttpStatus;
use Utils\Log;
use Utils\Sanitizacao;
use Utils\Validate;

/**
 * Pedido do cliente logado com e-mail confirmado: lê a sacola do cookie, recalcula preços e frete no servidor e, numa
 * transação com as variações travadas, grava a fotografia do pedido (com o meio de pagamento e a conta PIX) e dos itens e
 * reserva o estoque por 2 h e abre a linha do tempo (historico). O cliente só vê os próprios pedidos; o painel (administrador)
 * lista, detalha e muda a situação (ações da máquina de estados, sempre pedido travado → variações, por transição
 * condicional) e expira os vencidos sem tarefa agendada. O arrependimento (desistência da compra, E15) do cliente cria a
 * devolução com o recibo; o painel a conduz (receber, avaliar os itens, recusar) pelas mesmas ações.
 * Estende o ControllerFrete para cotar de novo com a mesma lógica da tela da sacola.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ControllerPedido extends ControllerFrete {

    const MENSAGEM_NAO_VERIFICADO = "Confirme seu e-mail para finalizar a compra.";
    const MENSAGEM_FRETE = "Calcule o frete novamente.";
    const MENSAGEM_SACOLA_VAZIA = "Sua sacola está vazia.";
    const MENSAGEM_ERRO_PEDIDO = "Não foi possível finalizar o pedido. Tente novamente.";
    const MENSAGEM_ACEITE_TERMOS = "Aceite os termos de uso para finalizar a compra.";
    const MENSAGEM_ACEITE_PRIVACIDADE = "Aceite a política de privacidade para finalizar a compra.";
    const MENSAGEM_ACEITE_AMBOS = "Aceite os termos de uso e a política de privacidade para finalizar a compra.";
    const MENSAGEM_RECEBIMENTO = "Esta forma de pagamento não está mais disponível. Escolha outra.";
    const MENSAGEM_PEDIDO_NAO_ENCONTRADO = "Pedido não encontrado.";
    const MENSAGEM_PERIODO = "A data final não pode ser anterior à inicial.";
    const MENSAGEM_DATA = "Informe a data no formato AAAA-MM-DD.";
    // Exportação em CSV (painel): limite de pedidos e cabeçalho (mesma ordem de getLinhaCsv).
    const LIMITE_CSV = 20000;
    const MENSAGEM_LIMITE_CSV = "Há mais de 20.000 pedidos neste filtro. Reduza o período para exportar.";
    const COLUNAS_CSV = ["Pedido", "Data", "Situação", "Pagamento", "Envio", "Comprador", "E-mail", "Telefone", "Cidade/UF", "Itens",
        "Subtotal sem desconto", "Desconto", "Frete", "Total", "Rastreio", "Nota fiscal"];
    // Ações do painel que entram na auditoria (a avaliação e a recusa da devolução são auditadas à parte, com o resumo).
    const AUDITORIAS = [
        ModelPedido::ACAO_CONFIRMAR => ModelAuditoria::PEDIDO_CONFIRMAR,
        ModelPedido::ACAO_CANCELAR => ModelAuditoria::PEDIDO_CANCELAR,
        ModelPedido::ACAO_ESTORNAR => ModelAuditoria::PEDIDO_ESTORNAR
    ];
    // Deadlock: o banco desfaz a transação inteira, que é repetida uma vez.
    const TENTATIVAS = 2;
    // Sorteios do protocolo da devolução se o sorteado já existir.
    const TENTATIVAS_PROTOCOLO = 5;
    const TAMANHO_TEXTO_FRETE = 60;
    // Ações do painel: resultado da transação.
    const ACAO_OK = 1;
    const ACAO_NAO_ENCONTRADO = 2;
    const ACAO_RECUSADA = 3;
    const ACAO_MUDOU = 4;
    const ACAO_ERRO = 5;
    const MENSAGEM_MUDOU = "O pedido mudou; atualize a tela.";
    const MENSAGEM_ERRO_ACAO = "Não foi possível atualizar o pedido. Tente novamente.";
    const DESCRICAO_EXPIRADO = "Prazo de pagamento vencido; pedido expirado";
    const DESCRICAO_REVISAO = "Pagamento confirmado depois do prazo, sem estoque livre para todos os itens; pedido em revisão";
    const OBSERVACAO_BAIXA = "Baixa do pedido pago";
    const OBSERVACAO_DEVOLVIDO = "Estoque devolvido pelo cancelamento do pedido";
    const DESCRICAO_DEVOLUCAO = "Devolução registrada; estorno pendente (o estoque volta só após a avaliação dos itens)";
    const MENSAGEM_ERRO_ARREPENDIMENTO = "Não foi possível registrar a desistência. Tente novamente.";
    const MENSAGEM_ARREPENDIMENTO_SITUACAO = "Só é possível desistir de um pedido pago.";
    const MENSAGEM_ARREPENDIMENTO_PRAZO = "O prazo de 7 dias depois da entrega para desistir da compra terminou.";
    // Pedidos vencidos expirados por chamada (o resto fica para a próxima abertura).
    const LIMITE_EXPIRACAO = 50;

    // A última gravação bateu na chave única (id_usuario, chave): outra requisição com a mesma chave criou o pedido.
    private $duplicado = false;
    private $aceitou = false;

    // E-mail "pedido recebido" gravado na transação do pedido; só é enviado depois do commit.
    private $notificacao = null;

    // E-mails gravados nas transações desta requisição (pedido, ações do painel, expiração); enviados depois da resposta.
    private $notificacoes = [];

    // O arrependimento da requisição criou a devolução (201) ou já existia (200).
    private $devolucaoCriada = false;

    // Filtros do painel lidos da query string por lerFiltros (situação, período e só com devolução).
    private $filtroSituacao = null;
    private $filtroDe = null;
    private $filtroAte = null;
    private $filtroDevolucao = false;

    /**
     * GET: pedidos do cliente logado, do mais novo para o mais antigo, com os itens.
     */
    public function listar() {
        $persistencia = new PersistenciaPedido();
        $pedidos = $persistencia->carregarItens($persistencia->getByUsuario($this->getIdUsuarioLogado()));
        if ($pedidos === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($pedidos);
    }

    /**
     * GET ?id=N: um pedido do cliente logado com os itens. Pedido de outro cliente responde 404, igual ao inexistente.
     */
    public function detalhe() {
        $id = $this->getQueryInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_PEDIDO_NAO_ENCONTRADO);
            return;
        }
        $persistencia = new PersistenciaPedido();
        $pedido = $persistencia->getByUsuarioId($this->getIdUsuarioLogado(), $id);
        if ($pedido === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($pedido === null) {
            $this->responderNaoEncontrado(self::MENSAGEM_PEDIDO_NAO_ENCONTRADO);
            return;
        }
        $this->responderPedido($pedido, HttpStatus::OK);
    }

    /**
     * Painel, GET: pedidos de todos os clientes, paginados no servidor (pagina, por_pagina, ordem, direcao: ver lerPagina).
     * Filtros: busca (número do pedido, nome ou e-mail do comprador), situacao (1 aguardando, 2 pago, 3 cancelado, 4 expirado:
     * o vencido conta como expirado), devolucao=1 (só com devolução solicitada ou recebida) e o período de/ate (AAAA-MM-DD, ate inclusive). Sem ordem pedida, do mais novo ao mais antigo.
     */
    public function listarPainel() {
        $pagina = $this->lerPagina(PersistenciaPedido::ORDENS);
        if ($pagina === null) {
            return;
        }
        $validate = new Validate();
        $this->lerFiltros($validate);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        // Sem tarefa agendada: abrir a lista grava como expirados os aguardando vencidos (e-mails depois da resposta).
        $this->expirarVencidos();
        $persistencia = new PersistenciaPedido();
        $pedidos = $persistencia->carregarDevolucoes($persistencia->carregarItens($persistencia->getPagina($this->filtroSituacao, $this->filtroDe, $this->filtroAte, $this->filtroDevolucao, $pagina)));
        if ($pedidos === null) {
            $this->responderErroInterno();
            $this->enviarNotificacoes();
            return;
        }
        foreach ($pedidos as $pedido) {
            $pedido->setResumido(true);
        }
        $this->responderPagina($pedidos, $pagina);
        $this->enviarNotificacoes();
    }

    /**
     * Painel, GET: exporta em CSV (baixa o arquivo "pedidos-AAAAMMDD-HHMM.csv") os pedidos dos mesmos filtros e da mesma ordem da
     * lista, sem paginação: número, data, situações, comprador (sem CPF), entrega, itens, valores, rastreio e nota. Passou de
     * LIMITE_CSV pedidos responde 422 pedindo para filtrar o período. A exportação fica na auditoria (só os filtros usados).
     */
    public function exportarCsv() {
        $pagina = $this->lerPagina(PersistenciaPedido::ORDENS);
        if ($pagina === null) {
            return;
        }
        $validate = new Validate();
        $this->lerFiltros($validate);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaPedido();
        $total = $persistencia->contarFiltrados($this->filtroSituacao, $this->filtroDe, $this->filtroAte, $this->filtroDevolucao, $pagina->getBusca());
        if ($total === null) {
            $this->responderErroInterno();
            return;
        }
        if ($total > self::LIMITE_CSV) {
            $this->responderErro(self::MENSAGEM_LIMITE_CSV, HttpStatus::UNPROCESSABLE_ENTITY);
            return;
        }
        $pedidos = $persistencia->carregarItens($persistencia->getFiltrados($this->filtroSituacao, $this->filtroDe, $this->filtroAte, $this->filtroDevolucao, $pagina));
        if ($pedidos === null) {
            $this->responderErroInterno();
            return;
        }

        $recorte = ModelPedido::getRecorteExportacao($this->filtroSituacao, $this->filtroDe, $this->filtroAte, $this->filtroDevolucao, $pagina->getBusca(), count($pedidos));
        if (!$this->auditar(ModelAuditoria::PEDIDO_EXPORTAR, ModelAuditoria::ENTIDADE_PEDIDO, null, null, $recorte)) {
            $this->responderErroInterno();
            return;
        }

        $csv = new Csv();
        $csv->adicionarLinha(self::COLUNAS_CSV);
        foreach ($pedidos as $pedido) {
            $csv->adicionarLinha($this->getLinhaCsv($pedido));
        }
        $csv->enviar("pedidos-" . date("Ymd-Hi") . ".csv");
    }

    /**
     * Células de um pedido no CSV, na ordem de COLUNAS_CSV. Valores em reais como número, datas como dd/mm/aaaa hh:mm; o CPF
     * e o endereço completo ficam de fora.
     */
    private function getLinhaCsv($pedido) {
        $local = "Retirada";
        if (!$pedido->isRetirada()) {
            $local = $pedido->getCidade() . "/" . $pedido->getUf();
        }
        return [
            (int) $pedido->getId(),
            Csv::formatarDataHora($pedido->getCriadoEm()),
            $pedido->getSituacaoDescricao(),
            $pedido->getPagamentoSituacaoDescricao(),
            $pedido->getEnvioSituacaoDescricao(),
            $pedido->getNome(),
            $pedido->getEmail(),
            $pedido->getTelefoneFormatado(),
            $local,
            $pedido->getQuantidadeItens(),
            $this->getValorCsv($pedido->getSubtotalBruto()),
            $this->getValorCsv($pedido->getDesconto()),
            $this->getValorCsv($pedido->getFrete()),
            $this->getValorCsv($pedido->getTotal()),
            $pedido->getRastreio(),
            $pedido->getNotaNumero()
        ];
    }

    /**
     * Valor decimal do banco ("123.45") em reais como float (o Csv escreve sempre com duas casas e vírgula, até "0,00").
     */
    private function getValorCsv($valor) {
        return (float) Dinheiro::paraDecimal(Dinheiro::paraCentavos($valor));
    }

    /**
     * Lê da query string os filtros da lista do painel (situacao, de, ate e devolucao=1) para as propriedades filtro*; o que for
     * inválido vira erro no Validate.
     */
    private function lerFiltros($validate) {
        $this->filtroSituacao = $this->lerSituacaoFiltro($validate);
        $this->filtroDe = $this->lerDataFiltro("de", $validate);
        $this->filtroAte = $this->lerDataFiltro("ate", $validate);
        $this->filtroDevolucao = $this->getQueryTexto("devolucao") === "1";
        if ($this->filtroDe !== null && $this->filtroAte !== null && $this->filtroDe > $this->filtroAte) {
            $validate->addError("ate", self::MENSAGEM_PERIODO);
        }
    }

    /**
     * Painel, GET ?id=N: o pedido completo pela fotografia (comprador com CPF mascarado, entrega ou retirada, frete, pagamento
     * com a conta PIX da compra, itens e totais) com a linha do tempo em ordem cronológica e as notificações (e-mails) dele.
     * Nada é relido do cadastro de produto, de cliente ou da loja.
     */
    public function detalharPainel() {
        $id = $this->getQueryInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_PEDIDO_NAO_ENCONTRADO);
            return;
        }
        $this->responderDetalhePainel($id);
    }

    /**
     * Responde o pedido completo do painel (com linha do tempo, e-mails e as ações permitidas agora), ou 404.
     */
    private function responderDetalhePainel($id) {
        $persistencia = new PersistenciaPedido();
        $pedido = $persistencia->getById($id);
        if ($pedido === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($pedido === null) {
            $this->responderNaoEncontrado(self::MENSAGEM_PEDIDO_NAO_ENCONTRADO);
            return;
        }

        $persistenciaHistorico = new PersistenciaHistorico();
        $persistenciaNotificacao = new PersistenciaNotificacao();
        $historico = $persistenciaHistorico->getByPedido($id);
        $notificacoes = $persistenciaNotificacao->getByPedido($id);
        if ($historico === null || $notificacoes === null || $persistencia->carregarItens([$pedido]) === null
            || !$this->carregarDevolucao($pedido, true)) {
            $this->responderErroInterno();
            return;
        }
        $pedido->setHistorico($historico);
        $pedido->setNotificacoes($notificacoes);
        $pedido->setComAcoes(true);
        $this->responderSucesso($pedido);
    }

    /**
     * Situação do filtro do painel (query "situacao", número de ModelPedido::SITUACOES); fora da lista vira erro no Validate.
     */
    private function lerSituacaoFiltro($validate) {
        $texto = $this->getQueryTexto("situacao");
        if ($texto === null) {
            return null;
        }
        $situacao = null;
        if (ctype_digit($texto) && strlen($texto) <= 2) {
            $situacao = (int) $texto;
        }
        if (!ModelPedido::isSituacaoValida($situacao)) {
            $validate->addError("situacao", "Situação inválida.");
            return null;
        }
        return $situacao;
    }

    /**
     * Data do filtro (query "de" ou "ate", AAAA-MM-DD); data inexistente ou em outro formato vira erro no Validate.
     */
    private function lerDataFiltro($nome, $validate) {
        $texto = $this->getQueryTexto($nome);
        if ($texto === null) {
            return null;
        }
        if (!DateUtils::isDataValida($texto)) {
            $validate->addError($nome, self::MENSAGEM_DATA);
            return null;
        }
        return $texto;
    }

    /**
     * POST: chave (UUID da tentativa), nome, email, telefone, cpf, recebimento (id de um meio de pagamento disponível), frete
     * (codigo da cotação) e, fora da retirada, cep, logradouro, numero, complemento?, bairro, cidade e uf. Mesma chave
     * devolve o pedido já criado (200); senão 201. Antes, numa transação própria, os aguardando vencidos viram expirados;
     * todos os e-mails (do pedido e da expiração) saem depois da resposta.
     */
    public function criar() {
        $this->expirarVencidos();
        $this->gravarPedido();
        $this->enviarNotificacoes();
    }

    private function gravarPedido() {
        $usuario = self::getUsuarioLogado();
        if ($usuario === null || !$usuario->isVerificado()) {
            $this->responderErro(self::MENSAGEM_NAO_VERIFICADO, HttpStatus::FORBIDDEN);
            return;
        }

        $validate = new Validate();
        $codigoFrete = $this->getTexto("frete");
        $pedido = $this->lerPedido($codigoFrete, $validate);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }
        $pedido->setIdUsuario((int) $usuario->getId());

        $persistenciaPedido = new PersistenciaPedido();
        $existente = $persistenciaPedido->getByUsuarioChave($pedido->getIdUsuario(), $pedido->getChave());
        if ($existente === null && $persistenciaPedido->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($existente !== null) {
            $this->responderPedido($existente, HttpStatus::OK);
            return;
        }

        // Conferência antes da sacola e da cotação; a fotografia definitiva é relida dentro da transação.
        $recebimento = $this->aplicarRecebimento($pedido, $validate);
        if ($recebimento === null) {
            $this->responderErroInterno();
            return;
        }
        if (!$recebimento) {
            $this->responderErroValidacao($validate);
            return;
        }

        $chaveSacola = $this->getChaveSacola();
        $itens = $this->carregarSacola($chaveSacola);
        if ($itens === null) {
            $this->responderErroInterno();
            return;
        }
        if (count($itens) === 0) {
            $validate->addError("sacola", self::MENSAGEM_SACOLA_VAZIA);
            $this->responderErroValidacao($validate);
            return;
        }
        // Conferência antes da cotação (a definitiva é na transação, com as variações travadas).
        $this->conferirItens($itens, $validate);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        // Frete cotado de novo aqui, fora da transação; o valor da tela nunca é usado.
        $cotacao = $this->escolherFrete($pedido, $itens, $codigoFrete, $validate);
        if ($cotacao === null) {
            if (!$validate->check()) {
                $this->responderErroValidacao($validate);
                return;
            }
            $this->responderErroInterno();
            return;
        }
        $this->aplicarFrete($pedido, $cotacao);

        $gravado = null;
        for ($tentativa = 1; $tentativa <= self::TENTATIVAS && $gravado === null; $tentativa++) {
            $validate = new Validate();
            $gravado = $this->gravar($pedido, $itens, $chaveSacola, $validate);
            if ($gravado === null && !Conexao::isDeadlock()) {
                break;
            }
        }

        if ($gravado !== null) {
            $this->responderCriado($this->recarregar($gravado));
            $this->notificacoes[] = $this->notificacao;
            return;
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }
        if ($this->duplicado) {
            $existente = $persistenciaPedido->getByUsuarioChave($pedido->getIdUsuario(), $pedido->getChave());
            if ($existente !== null) {
                $this->responderPedido($existente, HttpStatus::OK);
                return;
            }
        }
        $this->responderErro(self::MENSAGEM_ERRO_PEDIDO, HttpStatus::INTERNAL_SERVER_ERROR);
    }

    /**
     * Lê e valida a entrada num ModelPedido (comprador e, fora da retirada, endereço). O CPF nunca vai para o Log nem para
     * a mensagem de erro.
     */
    private function lerPedido($codigoFrete, $validate) {
        $chave = $this->getTexto("chave");
        if ($chave !== null) {
            $chave = strtolower($chave);
        }
        $nome = $this->getTexto("nome");
        $email = $this->getEmail("email");
        $telefone = Sanitizacao::digitos($this->getRequest()->getParametro("telefone"));
        $cpf = Sanitizacao::digitos($this->getRequest()->getParametro("cpf"));
        $idRecebimento = $this->getInteiro("recebimento");

        if (!ModelPedido::isChaveValida($chave)) {
            $validate->addError("chave", "Atualize a página e tente novamente.");
        }
        $validate->required("frete", $codigoFrete)->max("frete", $codigoFrete, ModelPedido::TAMANHO_FRETE);
        $validate->required("nome", $nome)->max("nome", $nome, ModelPedido::TAMANHO_NOME);
        $validate->required("email", $email)->email("email", $email)->max("email", $email, ModelPedido::TAMANHO_EMAIL);
        $validate->required("telefone", $telefone);
        if ($telefone !== null && !ModelPedido::isTelefoneValido($telefone)) {
            $validate->addError("telefone", "Informe o telefone com DDD, só números (10 ou 11 dígitos).");
        }
        $validate->required("cpf", $cpf)->cpf("cpf", $cpf);
        $this->aceitou = $this->getBooleano("aceite") === true;
        $mensagemAceite = $this->getMensagemAceite();
        if ($mensagemAceite !== null && !$this->aceitou) {
            $validate->addError("aceite", $mensagemAceite);
        }
        if ($idRecebimento === null) {
            $validate->addError("recebimento", "Escolha a forma de pagamento.");
        }

        $pedido = new ModelPedido();
        $pedido->setChave($chave);
        $pedido->setNome($nome);
        $pedido->setEmail($email);
        $pedido->setTelefone($telefone);
        $pedido->setCpf($cpf);
        $pedido->setIdRecebimento($idRecebimento);
        // Na retirada o endereço não é pedido nem guardado.
        if (!ModelCotacao::isCodigoRetirada($codigoFrete)) {
            $this->lerEndereco($pedido, $validate);
        }
        return $pedido;
    }

    private function lerEndereco($pedido, $validate) {
        $cep = Sanitizacao::digitos($this->getRequest()->getParametro("cep"));
        $logradouro = $this->getTexto("logradouro");
        $numero = $this->getTexto("numero");
        $complemento = $this->getTexto("complemento");
        $bairro = $this->getTexto("bairro");
        $cidade = $this->getTexto("cidade");
        $uf = $this->getTexto("uf");
        if ($uf !== null) {
            $uf = strtoupper($uf);
        }

        $validate->required("cep", $cep);
        if ($cep !== null && !ModelTransportadora::isCepValido($cep)) {
            $validate->addError("cep", "Informe um CEP válido, com 8 números.");
        }
        $validate->required("logradouro", $logradouro)->max("logradouro", $logradouro, ModelPedido::TAMANHO_LOGRADOURO);
        $validate->required("numero", $numero)->max("numero", $numero, ModelPedido::TAMANHO_NUMERO);
        $validate->max("complemento", $complemento, ModelPedido::TAMANHO_COMPLEMENTO);
        $validate->required("bairro", $bairro)->max("bairro", $bairro, ModelPedido::TAMANHO_BAIRRO);
        $validate->required("cidade", $cidade)->max("cidade", $cidade, ModelPedido::TAMANHO_CIDADE);
        $validate->required("uf", $uf);
        if ($uf !== null && !ModelPedido::isUfValida($uf)) {
            $validate->addError("uf", "Selecione um estado (UF) válido.");
        }

        $pedido->setCep($cep);
        $pedido->setLogradouro($logradouro);
        $pedido->setNumero($numero);
        $pedido->setComplemento($complemento);
        $pedido->setBairro($bairro);
        $pedido->setCidade($cidade);
        $pedido->setUf($uf);
    }

    /**
     * Confere o meio de pagamento escolhido (ativo; no PIX manual, com a conta ativa) e copia para a fotografia do pedido o
     * nome, as instruções e a chave PIX de agora. false com o erro no Validate; null se deu erro no banco.
     */
    private function aplicarRecebimento($pedido, $validate) {
        $recebimento = null;
        if ($pedido->getIdRecebimento() !== null) {
            $persistencia = new PersistenciaRecebimento();
            $recebimento = $persistencia->getById($pedido->getIdRecebimento());
            if ($recebimento === null && $persistencia->isErro()) {
                return null;
            }
        }
        $conta = null;
        if ($recebimento !== null && $recebimento->getIdConta() !== null) {
            $persistenciaConta = new PersistenciaConta();
            $conta = $persistenciaConta->getById($recebimento->getIdConta());
            if ($conta === null && $persistenciaConta->isErro()) {
                return null;
            }
        }
        if ($recebimento === null || !$recebimento->isDisponivel($conta)) {
            $validate->addError("recebimento", self::MENSAGEM_RECEBIMENTO);
            return false;
        }
        $pedido->aplicarRecebimento($recebimento, $conta);
        return true;
    }

    /**
     * Cada item precisa estar à venda (produto publicado) e com disponível (físico menos reservas ativas) suficiente;
     * o que faltar vira erro no Validate, um por item ("item-<id da variação>").
     */
    private function conferirItens($itens, $validate) {
        foreach ($itens as $item) {
            if (!$item->isDisponivel()) {
                $validate->addError("item-" . (int) $item->getIdVariacao(), $this->getMensagemItem($item));
            }
        }
    }

    /**
     * Mensagem do item que não pode ser comprado: nome, cor, tamanho e quanto há.
     */
    private function getMensagemItem($item) {
        $variacao = $item->getVariacao();
        $produto = $item->getProduto();
        if ($variacao === null || $produto === null || $variacao->getCor() === null || $variacao->getTamanho() === null) {
            return "Um item da sacola não está mais disponível. Remova-o para continuar.";
        }
        $descricao = $produto->getNome() . " (" . $variacao->getCor()->getNome() . ", " . $variacao->getTamanho()->getNome() . ")";
        $disponivel = $item->getEstoqueDisponivel();
        if (!$produto->isPublicado() || $disponivel <= 0) {
            return $descricao . " não está mais disponível. Remova-o para continuar.";
        }
        $unidades = " unidades disponíveis";
        if ($disponivel === 1) {
            $unidades = " unidade disponível";
        }
        return $descricao . ": só há " . $disponivel . $unidades . " (na sacola: " . (int) $item->getQuantidade() . ").";
    }

    /**
     * Cota de novo e encontra a opção pelo código escolhido na tela. Não achou (ou a API está fora): erro no Validate
     * ("Calcule o frete novamente."); null sem erro no Validate é falha no banco.
     */
    private function escolherFrete($pedido, $itens, $codigoFrete, $validate) {
        $entregas = $this->cotarEntregas($pedido->getCep(), $itens);
        if ($entregas === null) {
            return null;
        }
        foreach ($entregas as $entrega) {
            if ($entrega->getCodigo() === $codigoFrete) {
                return $entrega;
            }
        }
        $validate->addError("frete", self::MENSAGEM_FRETE);
        return null;
    }

    /**
     * Copia a opção de frete para a fotografia do pedido.
     */
    private function aplicarFrete($pedido, $cotacao) {
        $pedido->setIdTransportadora($cotacao->getIdTransportadora());
        $pedido->setTransportadora(mb_substr((string) $cotacao->getTransportadora(), 0, self::TAMANHO_TEXTO_FRETE));
        $pedido->setServico(mb_substr((string) $cotacao->getServico(), 0, self::TAMANHO_TEXTO_FRETE));
        $pedido->setPrazo(max(0, (int) $cotacao->getPrazo()));
        $pedido->setFrete(Dinheiro::paraTexto($cotacao->getValorCentavos()));
        $pedido->setRetirada(0);
        $pedido->setLocalRetirada(null);
        if ($cotacao->isRetirada()) {
            $pedido->setRetirada(1);
            if ($cotacao->getDescricao() !== null) {
                $pedido->setLocalRetirada(mb_substr((string) $cotacao->getDescricao(), 0, ModelTransportadora::TAMANHO_DESCRICAO));
            }
        }
    }

    /**
     * Numa transação: trava as variações (FOR UPDATE, id crescente), relê o meio de pagamento, produto, preço e reservado,
     * confere o disponível de cada item e grava pedido (com a fotografia do pagamento), itens e reservas, tirando os itens da sacola. Retorna o pedido gravado, ou null
     * (regra violada vai para o Validate; chave repetida marca duplicado; deadlock fica em Conexao::isDeadlock).
     */
    private function gravar($pedido, $itens, $chaveSacola, $validate) {
        $this->duplicado = false;
        $this->notificacao = null;
        if (!Conexao::iniciarTransacao()) {
            return null;
        }

        try {
            $ids = [];
            foreach ($itens as $item) {
                $ids[] = (int) $item->getIdVariacao();
            }
            $persistenciaVariacao = new PersistenciaVariacao();
            $persistenciaSacola = new PersistenciaSacola();
            // A trava vem antes de qualquer leitura: assim o reservado lido depois já inclui o que outra compra gravou.
            $travadas = $persistenciaVariacao->bloquear($ids);
            // Duplo envio com a mesma chave: o primeiro já gravou enquanto este esperava a trava.
            if ($travadas !== null && $this->isChaveGravada($pedido)) {
                $travadas = null;
            }
            // O meio de pagamento é relido aqui: a fotografia é a da conta no momento da gravação.
            if ($travadas !== null && $this->aplicarRecebimento($pedido, $validate) !== true) {
                $travadas = null;
            }
            if ($travadas !== null && $persistenciaSacola->carregarRelacionamentos($itens) !== null) {
                $this->conferirItens($itens, $validate);
                if ($validate->check() && $this->gravarDados($pedido, $itens, $chaveSacola) && Conexao::confirmarTransacao()) {
                    return $pedido;
                }
            }
        } catch (Throwable $ex) {
            Log::erro("Erro ao gravar o pedido", $ex);
        }

        Conexao::desfazerTransacao();
        return null;
    }

    /**
     * Já com as variações travadas, confere de novo se a chave virou pedido (marca duplicado). Erro no banco também
     * interrompe a gravação (true, sem duplicado).
     */
    private function isChaveGravada($pedido) {
        $persistencia = new PersistenciaPedido();
        $existente = $persistencia->getByUsuarioChave($pedido->getIdUsuario(), $pedido->getChave());
        if ($existente !== null) {
            $this->duplicado = true;
            return true;
        }
        return $persistencia->isErro();
    }

    /**
     * Insere o pedido (com os totais recalculados em centavos), os itens com a fotografia e as reservas, e tira os itens do
     * sacola. Retorna false se algo falhou (a transação é desfeita por quem chamou).
     */
    private function gravarDados($pedido, $itens, $chaveSacola) {
        $expiraEm = DateUtils::currentDateTimeMaisMinutos(ModelPedido::MINUTOS_RESERVA);
        $itensPedido = [];
        foreach ($itens as $item) {
            $itensPedido[] = $this->montarItem($item);
        }
        $pedido->setItens($itensPedido);
        $pedido->calcularTotais(Dinheiro::paraCentavos($pedido->getFrete()));
        $pedido->setSituacao(ModelPedido::SITUACAO_AGUARDANDO);
        $pedido->setExpiraEm($expiraEm);
        if (!$this->aplicarAceite($pedido)) {
            return false;
        }

        $persistenciaPedido = new PersistenciaPedido();
        if ($persistenciaPedido->insere($pedido) === null) {
            $this->duplicado = $persistenciaPedido->isDuplicidade();
            return false;
        }

        $persistenciaItem = new PersistenciaItem();
        $persistenciaReserva = new PersistenciaReserva();
        $idsVariacao = [];
        foreach ($itensPedido as $itemPedido) {
            $itemPedido->setIdPedido((int) $pedido->getId());
            if ($persistenciaItem->insere($itemPedido) === null) {
                return false;
            }
            $reserva = new ModelReserva();
            $reserva->setIdPedido((int) $pedido->getId());
            $reserva->setIdVariacao((int) $itemPedido->getIdVariacao());
            $reserva->setQuantidade((int) $itemPedido->getQuantidade());
            $reserva->setExpiraEm($expiraEm);
            if ($persistenciaReserva->insere($reserva) === null) {
                return false;
            }
            $idsVariacao[] = (int) $itemPedido->getIdVariacao();
        }

        // A linha do tempo abre com o pedido criado pelo cliente, na mesma transação.
        $persistenciaHistorico = new PersistenciaHistorico();
        if (!$persistenciaHistorico->registrar($pedido->getId(), ModelPedido::SITUACAO_AGUARDANDO, ModelHistorico::DESCRICAO_CRIADO, $pedido->getIdUsuario())) {
            return false;
        }

        // O e-mail do pedido é gravado na mesma transação (não se perde); o envio é depois do commit.
        $controllerNotificacao = new ControllerNotificacao();
        $this->notificacao = $controllerNotificacao->registrar($pedido, ModelNotificacao::EVENTO_RECEBIDO);
        if ($this->notificacao === null) {
            return false;
        }

        $persistenciaSacola = new PersistenciaSacola();
        return $persistenciaSacola->removerItens($chaveSacola, $idsVariacao);
    }

    /**
     * Mensagem do aceite exigido na compra, conforme as páginas de termos e de privacidade ativas (e o liga/desliga geral);
     * null se nenhuma está ativa (sem exigência). Erro no banco exige as duas, por segurança.
     */
    private function getMensagemAceite() {
        $persistenciaPagina = new PersistenciaPagina();
        $slugs = $persistenciaPagina->getSlugsAtivos();
        if ($slugs === null) {
            return self::MENSAGEM_ACEITE_AMBOS;
        }
        $termos = in_array(ModelPagina::SLUG_TERMOS, $slugs, true);
        $privacidade = in_array(ModelPagina::SLUG_PRIVACIDADE, $slugs, true);
        if ($termos && $privacidade) {
            return self::MENSAGEM_ACEITE_AMBOS;
        }
        if ($termos) {
            return self::MENSAGEM_ACEITE_TERMOS;
        }
        if ($privacidade) {
            return self::MENSAGEM_ACEITE_PRIVACIDADE;
        }
        return null;
    }

    /**
     * Grava no pedido as versões das páginas de termos de uso e de privacidade ativas agora, lidas do banco dentro da
     * transação da compra (a página desativada fica NULL). false se a página ativa não existe, deu erro ou o aceite exigido não
     * veio (o pedido não é gravado sem o registro do aceite).
     */
    private function aplicarAceite($pedido) {
        $persistenciaPagina = new PersistenciaPagina();
        $ativas = $persistenciaPagina->getAtivas();
        if ($ativas === null) {
            Log::erro("Não foi possível ler as páginas ativas para registrar o aceite do pedido.");
            return false;
        }
        foreach ($ativas as $pagina) {
            if ($pagina->getSlug() !== ModelPagina::SLUG_TERMOS && $pagina->getSlug() !== ModelPagina::SLUG_PRIVACIDADE) {
                continue;
            }
            if (!$this->aceitou) {
                return false;
            }
            if ($pagina->getSlug() === ModelPagina::SLUG_TERMOS) {
                $pedido->setTermosVersao((int) $pagina->getVersao());
            } else {
                $pedido->setPrivacidadeVersao((int) $pagina->getVersao());
            }
        }
        return true;
    }

    /**
     * Depois do commit e da resposta (onde o servidor deixa terminar a resposta antes), envia os e-mails gravados nesta
     * requisição. Falha de envio fica na lista do painel para reenvio e nunca afeta o pedido.
     */
    public function enviarNotificacoes() {
        if (empty($this->notificacoes)) {
            return;
        }
        Ambiente::encerrarResposta();
        $controllerNotificacao = new ControllerNotificacao();
        foreach ($this->notificacoes as $notificacao) {
            $controllerNotificacao->enviar($notificacao);
        }
        $this->notificacoes = [];
    }

    /**
     * Expiração sem tarefa agendada (chamada ao abrir a lista do painel, o checkout e ao criar pedido): se houver aguardando
     * com o prazo vencido (consulta barata, sem trava), numa transação trava até LIMITE_EXPIRACAO deles e marca cada um como
     * expirado por transição condicional, com o histórico do Sistema, o e-mail de cancelamento e as reservas apagadas. Um
     * pagamento confirmado ao mesmo tempo não se perde: os dois travam o pedido; quem chega depois relê o estado gravado.
     * Falha só vai para o Log (quem chamou segue normalmente); os e-mails ficam para enviarNotificacoes().
     */
    public function expirarVencidos() {
        $persistencia = new PersistenciaPedido();
        if ($persistencia->existeVencido() !== true) {
            return;
        }
        for ($tentativa = 1; $tentativa <= self::TENTATIVAS; $tentativa++) {
            if ($this->gravarExpiracao() || !Conexao::isDeadlock()) {
                return;
            }
        }
    }

    private function gravarExpiracao() {
        $anteriores = $this->notificacoes;
        if (!Conexao::iniciarTransacao()) {
            return false;
        }
        try {
            $persistencia = new PersistenciaPedido();
            $vencidos = $persistencia->carregarItens($persistencia->bloquearVencidos(self::LIMITE_EXPIRACAO));
            $ok = $vencidos !== null;
            $expirados = [];
            if ($ok) {
                foreach ($vencidos as $pedido) {
                    $novo = clone $pedido;
                    $novo->setSituacao(ModelPedido::SITUACAO_EXPIRADO);
                    $resultado = $this->mudar($pedido, $novo, self::DESCRICAO_EXPIRADO, ModelNotificacao::EVENTO_CANCELADO, null);
                    if ($resultado === self::ACAO_OK) {
                        $expirados[] = (int) $pedido->getId();
                    } else if ($resultado === self::ACAO_ERRO) {
                        $ok = false;
                        break;
                    }
                }
            }
            $persistenciaReserva = new PersistenciaReserva();
            if ($ok && $persistenciaReserva->removerPorPedidos($expirados) && Conexao::confirmarTransacao()) {
                return true;
            }
        } catch (Throwable $ex) {
            Log::erro("Erro ao expirar pedidos vencidos", $ex);
        }
        Conexao::desfazerTransacao();
        $this->notificacoes = $anteriores;
        return false;
    }

    /**
     * Painel, POST id: confirma o pagamento (PIX manual). Com estoque, baixa o físico e o pedido fica pago; pagamento depois
     * do prazo sem estoque livre deixa o pedido em revisão (pagamento aprovado, sem baixa).
     */
    public function confirmar() {
        $this->executarAcao(ModelPedido::ACAO_CONFIRMAR, null);
    }

    /**
     * Painel, POST id: tenta de novo a baixa do pedido em revisão; sem estoque livre responde 422 e nada muda.
     */
    public function liberar() {
        $this->executarAcao(ModelPedido::ACAO_LIBERAR, null);
    }

    public function separar() {
        $this->executarAcao(ModelPedido::ACAO_SEPARAR, null);
    }

    /**
     * Painel, POST id, rastreio (obrigatório fora da retirada): envio postado (na retirada, pronto para retirada) e e-mail.
     */
    public function postar() {
        $entrada = new ModelPedido();
        $rastreio = $this->getTexto("rastreio");
        if ($rastreio !== null) {
            $rastreio = strtoupper($rastreio);
        }
        $entrada->setRastreio($rastreio);
        $this->executarAcao(ModelPedido::ACAO_POSTAR, $entrada);
    }

    public function entregar() {
        $this->executarAcao(ModelPedido::ACAO_ENTREGAR, null);
    }

    /**
     * Painel, POST id, numero e chave (44 dígitos com o verificador, e o número precisa ser o da chave): grava a nota fiscal
     * digitada à mão, a partir do pagamento. Não muda situação; fica na linha do tempo.
     */
    public function nota() {
        $numero = Sanitizacao::digitos($this->getRequest()->getParametro("numero"));
        $chave = Sanitizacao::digitos($this->getRequest()->getParametro("chave"));
        $validate = new Validate();
        $validate->required("numero", $numero)->required("chave", $chave);
        if ($numero !== null && !ModelPedido::isNotaNumeroValido($numero)) {
            $validate->addError("numero", "Informe o número da nota, só números (até 9 dígitos).");
        }
        if ($chave !== null && !ModelPedido::isNotaChaveValida($chave)) {
            $validate->addError("chave", "Chave de acesso inválida: confira os 44 dígitos.");
        }
        if ($validate->check() && !ModelPedido::isNotaDaChave($numero, $chave)) {
            $validate->addError("numero", "O número não confere com o da chave de acesso.");
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }
        $entrada = new ModelPedido();
        $entrada->setNotaNumero(ltrim($numero, "0"));
        $entrada->setNotaChave($chave);
        $this->executarAcao(ModelPedido::ACAO_NOTA, $entrada);
    }

    /**
     * Painel, POST id: aguardando → cancelado (reserva apagada); pago e não postado → cancelado com o estoque de volta e
     * estorno pendente; revisão → cancelado com estorno pendente. Postado ou entregue é recusado (registre uma devolução).
     */
    public function cancelar() {
        $this->executarAcao(ModelPedido::ACAO_CANCELAR, null);
    }

    /**
     * Painel, POST id: postado ou entregue → envio em devolução e estorno pendente, sem devolver estoque (só após a
     * avaliação dos itens, E15).
     */
    public function devolucao() {
        $this->executarAcao(ModelPedido::ACAO_DEVOLUCAO, null);
    }

    /**
     * Painel, POST id: estorno pendente → estornado (o estorno é feito à mão fora do sistema; a E26 automatiza).
     */
    public function estornar() {
        $this->executarAcao(ModelPedido::ACAO_ESTORNAR, null);
    }

    /**
     * Painel, POST id: o produto devolvido chegou à loja (devolução solicitada, pedido já postado ou entregue). Registra a
     * devolução do pedido junto, se ainda não estava; o estoque só volta na avaliação.
     */
    public function receberDevolucao() {
        $this->executarAcao(ModelPedido::ACAO_RECEBER_DEVOLUCAO, null);
    }

    /**
     * Painel, POST id, quantidade_<id do item> (uma por item do pedido, de 0 até a comprada) e observacao opcional: a avaliação
     * dos itens recebidos. O que volta ao estoque vira entrada; o resto é avaria. Avaliar de novo é 422 e não mexe no estoque.
     */
    public function avaliarDevolucao() {
        $this->executarAcao(ModelPedido::ACAO_AVALIAR_DEVOLUCAO, null);
    }

    /**
     * Painel, POST id, observacao (justificativa obrigatória): recusa a devolução solicitada ou recebida e avisa o cliente.
     */
    public function recusarDevolucao() {
        $this->executarAcao(ModelPedido::ACAO_RECUSAR_DEVOLUCAO, null);
    }

    /**
     * Cliente, POST id e motivo (opcional, até 500): direito de arrependimento (CDC art. 49). Só o dono (pedido de outro é 404),
     * pedido pago ou concluído e até 7 dias corridos depois da entrega (senão 422). Cria a devolução com o protocolo (recibo),
     * abre o histórico do pedido e grava o e-mail de recibo na mesma transação; o e-mail sai depois da resposta. Repetir devolve
     * a mesma devolução (200), sem duplicar. Responde o pedido do cliente com a devolução (201 na criação).
     */
    public function arrepender() {
        $id = $this->getInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_PEDIDO_NAO_ENCONTRADO);
            return;
        }
        $motivo = $this->getTexto("motivo");
        $validate = new Validate();
        $validate->max("motivo", $motivo, ModelDevolucao::TAMANHO_MOTIVO);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $resultado = self::ACAO_ERRO;
        for ($tentativa = 1; $tentativa <= self::TENTATIVAS; $tentativa++) {
            $validate = new Validate();
            $resultado = $this->gravarArrependimento($id, $motivo, $validate);
            if ($resultado !== self::ACAO_ERRO || !Conexao::isDeadlock()) {
                break;
            }
        }

        if ($resultado === self::ACAO_OK) {
            $persistencia = new PersistenciaPedido();
            $pedido = $persistencia->getById($id);
            if ($pedido === null) {
                $this->responderErroInterno();
                $this->enviarNotificacoes();
                return;
            }
            $status = HttpStatus::OK;
            if ($this->devolucaoCriada) {
                $status = HttpStatus::CREATED;
            }
            $this->responderPedido($pedido, $status);
            $this->enviarNotificacoes();
            return;
        }
        if ($resultado === self::ACAO_NAO_ENCONTRADO) {
            $this->responderNaoEncontrado(self::MENSAGEM_PEDIDO_NAO_ENCONTRADO);
            return;
        }
        if ($resultado === self::ACAO_RECUSADA) {
            $this->responderErroValidacao($validate);
            return;
        }
        $this->responderErro(self::MENSAGEM_ERRO_ARREPENDIMENTO, HttpStatus::INTERNAL_SERVER_ERROR);
    }

    /**
     * Numa transação: trava o pedido, confere o dono e o prazo com ele travado e grava a devolução, o histórico e o e-mail.
     */
    private function gravarArrependimento($id, $motivo, $validate) {
        $this->notificacoes = [];
        $this->devolucaoCriada = false;
        if (!Conexao::iniciarTransacao()) {
            return self::ACAO_ERRO;
        }
        $resultado = self::ACAO_ERRO;
        try {
            $persistencia = new PersistenciaPedido();
            $pedido = $persistencia->bloquear($id);
            if ($pedido === null && !$persistencia->isErro()) {
                $resultado = self::ACAO_NAO_ENCONTRADO;
            } else if ($pedido !== null && (int) $pedido->getIdUsuario() !== (int) $this->getIdUsuarioLogado()) {
                $resultado = self::ACAO_NAO_ENCONTRADO;
            } else if ($pedido !== null) {
                $resultado = $this->criarDevolucao($pedido, $motivo, $validate);
            }
            if ($resultado === self::ACAO_OK) {
                if (Conexao::confirmarTransacao()) {
                    return self::ACAO_OK;
                }
                $resultado = self::ACAO_ERRO;
            }
        } catch (Throwable $ex) {
            Log::erro("Erro no arrependimento do pedido " . (int) $id, $ex);
            $resultado = self::ACAO_ERRO;
        }
        Conexao::desfazerTransacao();
        $this->notificacoes = [];
        $this->devolucaoCriada = false;
        return $resultado;
    }

    /**
     * Com o pedido travado: já existe devolução (ACAO_OK sem criar), fora do prazo ou da situação (422) ou cria a devolução
     * com um protocolo novo (se o sorteio repetir um existente, sorteia de novo), o histórico e o e-mail de recibo.
     */
    private function criarDevolucao($pedido, $motivo, $validate) {
        $persistencia = new PersistenciaDevolucao();
        $existente = $persistencia->getByPedido($pedido->getId());
        if ($existente === null && $persistencia->isErro()) {
            return self::ACAO_ERRO;
        }
        if ($existente !== null) {
            return self::ACAO_OK;
        }
        if (!$pedido->isArrependimentoPermitido()) {
            $mensagem = self::MENSAGEM_ARREPENDIMENTO_SITUACAO;
            if ($pedido->getArrependimentoAte() !== null) {
                $mensagem = self::MENSAGEM_ARREPENDIMENTO_PRAZO;
            }
            $validate->addError("arrependimento", $mensagem);
            return self::ACAO_RECUSADA;
        }

        $devolucao = new ModelDevolucao();
        $devolucao->setIdPedido((int) $pedido->getId());
        $devolucao->setIdUsuario((int) $this->getIdUsuarioLogado());
        $devolucao->setMotivo($motivo);
        $gravada = false;
        for ($sorteio = 1; $sorteio <= self::TENTATIVAS_PROTOCOLO && !$gravada; $sorteio++) {
            $devolucao->setProtocolo(ModelDevolucao::gerarProtocolo());
            $gravada = $persistencia->insere($devolucao) !== null;
            if (!$gravada && !$persistencia->isDuplicidade()) {
                return self::ACAO_ERRO;
            }
        }
        if (!$gravada) {
            return self::ACAO_ERRO;
        }
        // Relida para trazer a data e a hora gravadas pelo banco (vão no recibo).
        $devolucao = $persistencia->getByPedido($pedido->getId());
        if ($devolucao === null) {
            return self::ACAO_ERRO;
        }

        $persistenciaHistorico = new PersistenciaHistorico();
        $descricao = "Arrependimento solicitado (protocolo " . $devolucao->getProtocolo() . ")";
        if (!$persistenciaHistorico->registrar($pedido->getId(), $pedido->getSituacao(), $descricao, $this->getIdUsuarioLogado())) {
            return self::ACAO_ERRO;
        }
        $controllerNotificacao = new ControllerNotificacao();
        $notificacao = $controllerNotificacao->registrar($pedido, ModelNotificacao::EVENTO_ARREPENDIMENTO, null, $devolucao);
        if ($notificacao === null) {
            return self::ACAO_ERRO;
        }
        $this->notificacoes[] = $notificacao;
        $this->devolucaoCriada = true;
        return self::ACAO_OK;
    }

    /**
     * Executa a ação do painel numa transação (repetida uma vez em deadlock) e responde: o detalhe atualizado, 404, 422
     * (ação fora da máquina de estados ou dado inválido), 409 (o pedido mudou entre a leitura e a gravação) ou 500. Os
     * e-mails gravados na transação saem depois da resposta.
     */
    private function executarAcao($acao, $entrada) {
        $id = $this->getInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_PEDIDO_NAO_ENCONTRADO);
            return;
        }
        $validate = new Validate();
        $resultado = self::ACAO_ERRO;
        for ($tentativa = 1; $tentativa <= self::TENTATIVAS; $tentativa++) {
            $validate = new Validate();
            $resultado = $this->transitar($acao, $id, $entrada, $validate);
            if ($resultado !== self::ACAO_ERRO || !Conexao::isDeadlock()) {
                break;
            }
        }

        if ($resultado === self::ACAO_OK) {
            $this->responderDetalhePainel($id);
            $this->enviarNotificacoes();
            return;
        }
        if ($resultado === self::ACAO_NAO_ENCONTRADO) {
            $this->responderNaoEncontrado(self::MENSAGEM_PEDIDO_NAO_ENCONTRADO);
            return;
        }
        if ($resultado === self::ACAO_RECUSADA) {
            $this->responderErroValidacao($validate);
            return;
        }
        if ($resultado === self::ACAO_MUDOU) {
            $this->responderErro(self::MENSAGEM_MUDOU, HttpStatus::CONFLICT);
            return;
        }
        $this->responderErro(self::MENSAGEM_ERRO_ACAO, HttpStatus::INTERNAL_SERVER_ERROR);
    }

    /**
     * Numa transação: trava o pedido (antes de qualquer variação), confere a ação contra o estado travado e a aplica.
     * Devolve um dos ACAO_*; só ACAO_OK confirma a transação.
     */
    private function transitar($acao, $id, $entrada, $validate) {
        $this->notificacoes = [];
        if (!Conexao::iniciarTransacao()) {
            return self::ACAO_ERRO;
        }
        $resultado = self::ACAO_ERRO;
        try {
            $persistencia = new PersistenciaPedido();
            $pedido = $persistencia->bloquear($id);
            if ($pedido === null && !$persistencia->isErro()) {
                $resultado = self::ACAO_NAO_ENCONTRADO;
            }
            // Todo escritor da devolução trava o pedido antes, então ler a devolução aqui já é seguro. Erro: segue ACAO_ERRO.
            if ($pedido !== null && !$this->carregarDevolucao($pedido, true)) {
                $pedido = null;
            }
            if ($pedido !== null && !$pedido->isAcaoPermitida($acao)) {
                $validate->addError("acao", $pedido->getMensagemAcaoNegada($acao));
                $resultado = self::ACAO_RECUSADA;
            } else if ($pedido !== null && $persistencia->carregarItens([$pedido]) !== null) {
                $antes = $pedido->getRecorteAuditoria();
                $resultado = $this->aplicarAcao($acao, $pedido, $entrada, $validate);
                if ($resultado === self::ACAO_OK) {
                    $resultado = $this->auditarAcao($acao, $id, $antes);
                }
            }
            if ($resultado === self::ACAO_OK) {
                if (Conexao::confirmarTransacao()) {
                    return self::ACAO_OK;
                }
                $resultado = self::ACAO_ERRO;
            }
        } catch (Throwable $ex) {
            Log::erro("Erro na ação " . $acao . " do pedido " . (int) $id, $ex);
            $resultado = self::ACAO_ERRO;
        }
        Conexao::desfazerTransacao();
        $this->notificacoes = [];
        return $resultado;
    }

    /**
     * Auditoria da ação do painel (confirmar, cancelar, estornar), na transação da mudança: situações do pedido antes e depois.
     * Se a gravação falhar devolve ACAO_ERRO e a transação inteira é desfeita.
     */
    private function auditarAcao($acao, $id, $antes) {
        if (!isset(self::AUDITORIAS[$acao])) {
            return self::ACAO_OK;
        }
        $persistencia = new PersistenciaPedido();
        $depois = $persistencia->getById($id);
        if ($depois === null || !$this->auditarAlteracao(self::AUDITORIAS[$acao], ModelAuditoria::ENTIDADE_PEDIDO, (int) $id, $antes, $depois->getRecorteAuditoria())) {
            return self::ACAO_ERRO;
        }
        return self::ACAO_OK;
    }

    /**
     * Auditoria da avaliação ou da recusa da devolução (situação e resumo/justificativa), depois de a devolução mudar.
     */
    private function auditarDevolucao($resultado, $pedido, $antes) {
        if ($resultado !== self::ACAO_OK) {
            return $resultado;
        }
        $devolucao = $pedido->getDevolucao();
        if (!$this->auditarAlteracao(ModelAuditoria::DEVOLUCAO_AVALIAR, ModelAuditoria::ENTIDADE_DEVOLUCAO, (int) $devolucao->getId(), $antes, $devolucao->getRecorteAuditoria())) {
            return self::ACAO_ERRO;
        }
        return self::ACAO_OK;
    }

    private function aplicarAcao($acao, $pedido, $entrada, $validate) {
        $idUsuario = $this->getIdUsuarioLogado();
        $novo = clone $pedido;
        $agora = DateUtils::currentDateTime();
        if ($acao === ModelPedido::ACAO_CONFIRMAR) {
            return $this->confirmarPagamento($pedido, $idUsuario);
        }
        if ($acao === ModelPedido::ACAO_LIBERAR) {
            return $this->liberarRevisao($pedido, $idUsuario, $validate);
        }
        if ($acao === ModelPedido::ACAO_CANCELAR) {
            return $this->cancelarPedido($pedido, $idUsuario);
        }
        if ($acao === ModelPedido::ACAO_SEPARAR) {
            $novo->setEnvioSituacao(ModelPedido::ENVIO_SEPARANDO);
            return $this->mudar($pedido, $novo, "Separação dos itens iniciada", null, $idUsuario);
        }
        if ($acao === ModelPedido::ACAO_POSTAR) {
            return $this->postarPedido($pedido, $entrada, $idUsuario, $validate);
        }
        if ($acao === ModelPedido::ACAO_ENTREGAR) {
            $novo->setEnvioSituacao(ModelPedido::ENVIO_ENTREGUE)->setSituacao(ModelPedido::SITUACAO_CONCLUIDO)->setEntregueEm($agora);
            $descricao = "Pedido entregue";
            if ($pedido->isRetirada()) {
                $descricao = "Pedido retirado pelo cliente";
            }
            return $this->mudar($pedido, $novo, $descricao, null, $idUsuario);
        }
        if ($acao === ModelPedido::ACAO_NOTA) {
            $novo->setNotaNumero($entrada->getNotaNumero())->setNotaChave($entrada->getNotaChave());
            return $this->mudar($pedido, $novo, "Nota fiscal nº " . $entrada->getNotaNumero() . " registrada", null, $idUsuario);
        }
        if ($acao === ModelPedido::ACAO_DEVOLUCAO) {
            $novo->setEnvioSituacao(ModelPedido::ENVIO_DEVOLUCAO)->setPagamentoSituacao(ModelPedido::PAGAMENTO_ESTORNO_PENDENTE);
            return $this->mudar($pedido, $novo, self::DESCRICAO_DEVOLUCAO, null, $idUsuario);
        }
        if ($acao === ModelPedido::ACAO_RECEBER_DEVOLUCAO) {
            return $this->confirmarRecebimento($pedido, $idUsuario);
        }
        if ($acao === ModelPedido::ACAO_AVALIAR_DEVOLUCAO) {
            return $this->registrarAvaliacao($pedido, $idUsuario, $validate);
        }
        if ($acao === ModelPedido::ACAO_RECUSAR_DEVOLUCAO) {
            return $this->registrarRecusa($pedido, $idUsuario, $validate);
        }
        if ($acao === ModelPedido::ACAO_ESTORNAR) {
            $novo->setPagamentoSituacao(ModelPedido::PAGAMENTO_ESTORNADO);
            return $this->mudar($pedido, $novo, "Estorno do pagamento feito", null, $idUsuario);
        }
        return self::ACAO_ERRO;
    }

    /**
     * Pagamento: trava as variações (depois do pedido), confere o disponível para este pedido (físico menos as reservas
     * ativas dos outros) e baixa o físico com a movimentação de saída; sem estoque (só possível depois do prazo) o pedido vai
     * para revisão, com o pagamento aprovado e sem baixa. As reservas do pedido são apagadas nos dois casos.
     */
    private function confirmarPagamento($pedido, $idUsuario) {
        $variacoes = $this->travarVariacoes($pedido);
        $suficiente = null;
        if ($variacoes !== null) {
            $suficiente = $this->isEstoqueSuficiente($pedido, $variacoes);
        }
        if ($suficiente === null) {
            return self::ACAO_ERRO;
        }
        $novo = clone $pedido;
        $novo->setPagamentoSituacao(ModelPedido::PAGAMENTO_APROVADO)->setPagoEm(DateUtils::currentDateTime());
        if ($suficiente) {
            $novo->setSituacao(ModelPedido::SITUACAO_PAGO)->setEnvioSituacao(ModelPedido::ENVIO_AGUARDANDO);
            $descricao = "Pagamento confirmado; estoque baixado";
            if ($pedido->isPrazoVencido()) {
                $descricao = "Pagamento confirmado depois do prazo; havia estoque e ele foi baixado";
            }
            $resultado = $this->mudar($pedido, $novo, $descricao, ModelNotificacao::EVENTO_PAGO, $idUsuario);
            if ($resultado === self::ACAO_OK && !$this->movimentar($pedido, $variacoes, ModelEstoque::TIPO_SAIDA, $idUsuario, self::OBSERVACAO_BAIXA)) {
                $resultado = self::ACAO_ERRO;
            }
        } else {
            $novo->setSituacao(ModelPedido::SITUACAO_REVISAO);
            $resultado = $this->mudar($pedido, $novo, self::DESCRICAO_REVISAO, null, $idUsuario);
        }
        $persistenciaReserva = new PersistenciaReserva();
        if ($resultado === self::ACAO_OK && !$persistenciaReserva->removerPorPedidos([(int) $pedido->getId()])) {
            $resultado = self::ACAO_ERRO;
        }
        return $resultado;
    }

    /**
     * Revisão: com estoque livre agora, baixa o físico e o pedido fica pago (e-mail de pagamento); senão 422 sem mudar nada.
     */
    private function liberarRevisao($pedido, $idUsuario, $validate) {
        $variacoes = $this->travarVariacoes($pedido);
        $suficiente = null;
        if ($variacoes !== null) {
            $suficiente = $this->isEstoqueSuficiente($pedido, $variacoes);
        }
        if ($suficiente === null) {
            return self::ACAO_ERRO;
        }
        if (!$suficiente) {
            $validate->addError("acao", "Ainda não há estoque livre para todos os itens. Dê entrada no estoque ou cancele o pedido.");
            return self::ACAO_RECUSADA;
        }
        $novo = clone $pedido;
        $novo->setSituacao(ModelPedido::SITUACAO_PAGO)->setEnvioSituacao(ModelPedido::ENVIO_AGUARDANDO);
        $resultado = $this->mudar($pedido, $novo, "Revisão liberada; estoque baixado", ModelNotificacao::EVENTO_PAGO, $idUsuario);
        if ($resultado === self::ACAO_OK && !$this->movimentar($pedido, $variacoes, ModelEstoque::TIPO_SAIDA, $idUsuario, self::OBSERVACAO_BAIXA)) {
            return self::ACAO_ERRO;
        }
        return $resultado;
    }

    /**
     * Cancelamento pelo estado travado: aguardando apaga a reserva (o físico não mudou); pago e não postado devolve o estoque
     * com uma entrada ligada ao pedido e deixa o estorno pendente; revisão (sem baixa) só deixa o estorno pendente.
     */
    private function cancelarPedido($pedido, $idUsuario) {
        $novo = clone $pedido;
        $novo->setSituacao(ModelPedido::SITUACAO_CANCELADO)->setCanceladoEm(DateUtils::currentDateTime());
        if ($pedido->isAguardando()) {
            $resultado = $this->mudar($pedido, $novo, "Pedido cancelado pela loja", ModelNotificacao::EVENTO_CANCELADO, $idUsuario);
            $persistenciaReserva = new PersistenciaReserva();
            if ($resultado === self::ACAO_OK && !$persistenciaReserva->removerPorPedidos([(int) $pedido->getId()])) {
                return self::ACAO_ERRO;
            }
            return $resultado;
        }
        $novo->setPagamentoSituacao(ModelPedido::PAGAMENTO_ESTORNO_PENDENTE)->setEnvioSituacao(null);
        if ((int) $pedido->getSituacao() !== ModelPedido::SITUACAO_PAGO) {
            return $this->mudar($pedido, $novo, "Pedido em revisão cancelado; estorno pendente", ModelNotificacao::EVENTO_CANCELADO, $idUsuario);
        }
        $variacoes = $this->travarVariacoes($pedido);
        if ($variacoes === null) {
            return self::ACAO_ERRO;
        }
        $resultado = $this->mudar($pedido, $novo, "Pedido cancelado; estoque devolvido e estorno pendente", ModelNotificacao::EVENTO_CANCELADO, $idUsuario);
        if ($resultado === self::ACAO_OK && !$this->movimentar($pedido, $variacoes, ModelEstoque::TIPO_ENTRADA, $idUsuario, self::OBSERVACAO_DEVOLVIDO)) {
            return self::ACAO_ERRO;
        }
        // Desistência pedida antes da postagem: cancelar o pedido já resolve a devolução, na mesma transação.
        $devolucao = $pedido->getDevolucao();
        if ($resultado === self::ACAO_OK && $devolucao !== null && $devolucao->isAberta()) {
            $descricao = "Devolução concluída pelo cancelamento do pedido (protocolo " . $devolucao->getProtocolo() . ")";
            return $this->mudarDevolucao($novo, ModelDevolucao::SITUACAO_CONCLUIDA, "Pedido cancelado antes da postagem; estoque devolvido e estorno pendente.", $descricao, $idUsuario, null);
        }
        return $resultado;
    }

    /**
     * Devolução: o item chegou à loja. Se o envio ainda não estava em devolução, a ação "devolucao" é feita junto (envio →
     * devolução, pagamento → estorno pendente). O estoque não muda: só a avaliação dos itens devolve.
     */
    private function confirmarRecebimento($pedido, $idUsuario) {
        if ($pedido->isAcaoPermitida(ModelPedido::ACAO_DEVOLUCAO)) {
            $novo = clone $pedido;
            $novo->setEnvioSituacao(ModelPedido::ENVIO_DEVOLUCAO)->setPagamentoSituacao(ModelPedido::PAGAMENTO_ESTORNO_PENDENTE);
            $resultado = $this->mudar($pedido, $novo, self::DESCRICAO_DEVOLUCAO, null, $idUsuario);
            if ($resultado !== self::ACAO_OK) {
                return $resultado;
            }
        }
        $devolucao = $pedido->getDevolucao();
        return $this->mudarDevolucao($pedido, ModelDevolucao::SITUACAO_RECEBIDA, $devolucao->getObservacao(),
            "Devolução recebida na loja (protocolo " . $devolucao->getProtocolo() . ")", $idUsuario, null);
    }

    /**
     * Devolução recebida: para cada item do pedido, quantidade_<id do item> diz quantas unidades voltam ao estoque (0 até a
     * comprada; o resto é avaria). Trava as variações (id crescente, depois do pedido), grava uma entrada por variação ligada ao
     * pedido e conclui a devolução com o resumo. Item de variação excluída só pode ser avaria. observacao é opcional.
     */
    private function registrarAvaliacao($pedido, $idUsuario, $validate) {
        $voltaram = 0;
        $avariados = 0;
        $quantidades = [];
        foreach ($pedido->getItens() as $item) {
            $campo = "quantidade_" . (int) $item->getId();
            $quantidade = $this->getInteiro($campo);
            $comprada = (int) $item->getQuantidade();
            if ($quantidade === null || $quantidade < 0 || $quantidade > $comprada) {
                $validate->addError($campo, "Informe de 0 a " . $comprada . " unidades para " . $item->getProduto() . ".");
                continue;
            }
            if ($quantidade > 0 && $item->getIdVariacao() === null) {
                $validate->addError($campo, $item->getProduto() . " foi excluído do cadastro: só pode ser registrado como avaria.");
                continue;
            }
            $voltaram += $quantidade;
            $avariados += $comprada - $quantidade;
            if ($quantidade > 0) {
                $idVariacao = (int) $item->getIdVariacao();
                if (!isset($quantidades[$idVariacao])) {
                    $quantidades[$idVariacao] = 0;
                }
                $quantidades[$idVariacao] += $quantidade;
            }
        }
        $nota = $this->getTexto("observacao");
        $validate->max("observacao", $nota, ModelDevolucao::TAMANHO_NOTA_AVALIACAO);
        if (!$validate->check()) {
            return self::ACAO_RECUSADA;
        }

        $devolucao = $pedido->getDevolucao();
        $persistenciaVariacao = new PersistenciaVariacao();
        $variacoes = $persistenciaVariacao->bloquear(array_keys($quantidades));
        if ($variacoes === null) {
            return self::ACAO_ERRO;
        }
        if (count($variacoes) !== count($quantidades)) {
            $validate->addError("acao", "Uma variação dos itens foi excluída do estoque: registre essas unidades como avaria.");
            return self::ACAO_RECUSADA;
        }
        $persistenciaEstoque = new PersistenciaEstoque();
        foreach ($variacoes as $variacao) {
            $movimentacao = new ModelEstoque();
            $movimentacao->setTipo(ModelEstoque::TIPO_ENTRADA)->setQuantidade($quantidades[(int) $variacao->getId()])
                ->setIdVariacao((int) $variacao->getId())->setIdUsuario($idUsuario)->setIdPedido((int) $pedido->getId())
                ->setReferencia("Pedido nº " . (int) $pedido->getId())
                ->setObservacoes("Devolução " . $devolucao->getProtocolo() . " avaliada: unidades que voltaram ao estoque");
            $saldo = $movimentacao->calcularSaldo((int) $variacao->getQuantidade());
            $movimentacao->setSaldoResultante($saldo);
            $variacao->setQuantidade($saldo);
            if (!$persistenciaVariacao->altera($variacao) || $persistenciaEstoque->insere($movimentacao) === null) {
                return self::ACAO_ERRO;
            }
        }

        $resumo = ModelDevolucao::descreverAvaliacao($voltaram, $avariados);
        $observacao = $resumo . ".";
        if ($nota !== null) {
            $observacao .= " " . $nota;
        }
        $antes = $devolucao->getRecorteAuditoria();
        $resultado = $this->mudarDevolucao($pedido, ModelDevolucao::SITUACAO_CONCLUIDA, $observacao,
            "Devolução avaliada (protocolo " . $devolucao->getProtocolo() . "): " . $resumo, $idUsuario, null);
        return $this->auditarDevolucao($resultado, $pedido, $antes);
    }

    /**
     * Devolução solicitada ou recebida, fora das regras: a justificativa (observacao, obrigatória) vai para o cliente por
     * e-mail. Se o item já estava em devolução, o estorno pendente continua com o administrador.
     */
    private function registrarRecusa($pedido, $idUsuario, $validate) {
        $observacao = $this->getTexto("observacao");
        if ($observacao === null) {
            $validate->addError("observacao", "Informe a justificativa da recusa.");
        }
        $validate->max("observacao", $observacao, ModelDevolucao::TAMANHO_OBSERVACAO);
        if (!$validate->check()) {
            return self::ACAO_RECUSADA;
        }
        $devolucao = $pedido->getDevolucao();
        $antes = $devolucao->getRecorteAuditoria();
        $resultado = $this->mudarDevolucao($pedido, ModelDevolucao::SITUACAO_RECUSADA, $observacao,
            "Devolução recusada (protocolo " . $devolucao->getProtocolo() . ")", $idUsuario, ModelNotificacao::EVENTO_ARREPENDIMENTO);
        return $this->auditarDevolucao($resultado, $pedido, $antes);
    }

    /**
     * Grava a transição condicional da devolução (só se ainda estava na situação lida) e, junto, a linha do tempo do pedido
     * (situação atual do pedido, autor = o administrador) e o e-mail do evento (se houver), enviado só depois do commit.
     * ACAO_MUDOU se a devolução já tinha mudado.
     */
    private function mudarDevolucao($pedido, $situacao, $observacao, $descricao, $idUsuario, $evento) {
        $atual = $pedido->getDevolucao();
        $nova = clone $atual;
        $nova->setSituacao($situacao)->setObservacao($observacao);
        $persistencia = new PersistenciaDevolucao();
        $linhas = $persistencia->transicionar($atual, $nova);
        if ($linhas === null) {
            return self::ACAO_ERRO;
        }
        if ($linhas !== 1) {
            return self::ACAO_MUDOU;
        }
        $pedido->setDevolucao($nova);
        $persistenciaHistorico = new PersistenciaHistorico();
        if (!$persistenciaHistorico->registrar($pedido->getId(), $pedido->getSituacao(), $descricao, $idUsuario)) {
            return self::ACAO_ERRO;
        }
        if ($evento === null) {
            return self::ACAO_OK;
        }
        $controllerNotificacao = new ControllerNotificacao();
        $notificacao = $controllerNotificacao->registrar($pedido, $evento, null, $nova);
        if ($notificacao === null) {
            return self::ACAO_ERRO;
        }
        $this->notificacoes[] = $notificacao;
        return self::ACAO_OK;
    }

    /**
     * Postagem: fora da retirada exige o código de rastreio; na retirada o pedido fica pronto para retirada. E-mail de envio.
     */
    private function postarPedido($pedido, $entrada, $idUsuario, $validate) {
        $rastreio = null;
        if (!$pedido->isRetirada()) {
            $rastreio = $entrada->getRastreio();
            $validate->required("rastreio", $rastreio)->max("rastreio", $rastreio, ModelPedido::TAMANHO_RASTREIO);
            if ($rastreio !== null && !ModelPedido::isRastreioValido($rastreio)) {
                $validate->addError("rastreio", "Código de rastreio inválido: use letras, números e hífen.");
            }
            if (!$validate->check()) {
                return self::ACAO_RECUSADA;
            }
        }
        $novo = clone $pedido;
        $novo->setEnvioSituacao(ModelPedido::ENVIO_POSTADO)->setRastreio($rastreio)->setPostadoEm(DateUtils::currentDateTime());
        $descricao = "Pedido pronto para retirada";
        if ($rastreio !== null) {
            $descricao = "Pedido postado, rastreio " . $rastreio;
        }
        return $this->mudar($pedido, $novo, $descricao, ModelNotificacao::EVENTO_ENVIADO, $idUsuario);
    }

    /**
     * Grava a transição condicional e, junto, a linha do tempo (autor: o admin, ou null = Sistema) e o e-mail do evento (se
     * houver), que só é enviado depois do commit. ACAO_MUDOU se o pedido não estava mais no estado lido.
     */
    private function mudar($atual, $novo, $descricao, $evento, $idUsuario) {
        $persistencia = new PersistenciaPedido();
        $linhas = $persistencia->transicionar($atual, $novo);
        if ($linhas === null) {
            return self::ACAO_ERRO;
        }
        if ($linhas !== 1) {
            return self::ACAO_MUDOU;
        }
        $persistenciaHistorico = new PersistenciaHistorico();
        if (!$persistenciaHistorico->registrar($novo->getId(), $novo->getSituacao(), $descricao, $idUsuario)) {
            return self::ACAO_ERRO;
        }
        if ($evento === null) {
            return self::ACAO_OK;
        }
        $controllerNotificacao = new ControllerNotificacao();
        $notificacao = $controllerNotificacao->registrar($novo, $evento, $novo->getRastreio());
        if ($notificacao === null) {
            return self::ACAO_ERRO;
        }
        $this->notificacoes[] = $notificacao;
        return self::ACAO_OK;
    }

    /**
     * Unidades do pedido por variação (id => soma). Item cuja variação foi excluída fica fora (não há o que baixar).
     */
    private function getQuantidadesPorVariacao($pedido) {
        $quantidades = [];
        foreach ($pedido->getItens() as $item) {
            if ($item->getIdVariacao() === null) {
                continue;
            }
            $idVariacao = (int) $item->getIdVariacao();
            if (!isset($quantidades[$idVariacao])) {
                $quantidades[$idVariacao] = 0;
            }
            $quantidades[$idVariacao] += (int) $item->getQuantidade();
        }
        return $quantidades;
    }

    /**
     * Trava as variações dos itens (FOR UPDATE, id crescente; o pedido já está travado) e as devolve num mapa id => variação,
     * ou null se deu erro.
     */
    private function travarVariacoes($pedido) {
        $persistenciaVariacao = new PersistenciaVariacao();
        $lista = $persistenciaVariacao->bloquear(array_keys($this->getQuantidadesPorVariacao($pedido)));
        if ($lista === null) {
            return null;
        }
        $mapa = [];
        foreach ($lista as $variacao) {
            $mapa[(int) $variacao->getId()] = $variacao;
        }
        return $mapa;
    }

    /**
     * Cada item cabe no disponível para este pedido (físico menos as reservas ativas dos outros pedidos)? Item sem variação
     * não pode ser baixado (false). null se deu erro.
     */
    private function isEstoqueSuficiente($pedido, $variacoes) {
        foreach ($pedido->getItens() as $item) {
            if ($item->getIdVariacao() === null || !isset($variacoes[(int) $item->getIdVariacao()])) {
                return false;
            }
        }
        $quantidades = $this->getQuantidadesPorVariacao($pedido);
        $persistenciaReserva = new PersistenciaReserva();
        $reservado = $persistenciaReserva->getReservadoPorVariacao(array_keys($quantidades), $pedido->getId());
        if ($reservado === null) {
            return null;
        }
        foreach ($quantidades as $idVariacao => $quantidade) {
            $outros = 0;
            if (isset($reservado[$idVariacao])) {
                $outros = $reservado[$idVariacao];
            }
            if ((int) $variacoes[$idVariacao]->getQuantidade() - $outros < $quantidade) {
                return false;
            }
        }
        return true;
    }

    /**
     * Baixa (saída) ou devolve (entrada) o físico de cada variação do pedido e grava a movimentação com o saldo resultante,
     * ligada ao pedido e ao admin. As variações já estão travadas. false se algo falhou.
     */
    private function movimentar($pedido, $variacoes, $tipo, $idUsuario, $observacoes) {
        $persistenciaVariacao = new PersistenciaVariacao();
        $persistenciaEstoque = new PersistenciaEstoque();
        foreach ($this->getQuantidadesPorVariacao($pedido) as $idVariacao => $quantidade) {
            if (!isset($variacoes[$idVariacao])) {
                continue;
            }
            $variacao = $variacoes[$idVariacao];
            $movimentacao = new ModelEstoque();
            $movimentacao->setTipo($tipo)->setQuantidade($quantidade)->setIdVariacao($idVariacao)->setIdUsuario($idUsuario)
                ->setIdPedido((int) $pedido->getId())->setReferencia("Pedido nº " . (int) $pedido->getId())
                ->setObservacoes($observacoes);
            $saldo = $movimentacao->calcularSaldo((int) $variacao->getQuantidade());
            if ($saldo < 0) {
                return false;
            }
            $movimentacao->setSaldoResultante($saldo);
            $variacao->setQuantidade($saldo);
            if (!$persistenciaVariacao->altera($variacao) || $persistenciaEstoque->insere($movimentacao) === null) {
                return false;
            }
        }
        return true;
    }

    /**
     * Fotografia do item da sacola: produto, SKU, cor, tamanho, capa e preços (cobrado e normal) lidos agora do cadastro.
     */
    private function montarItem($item) {
        $variacao = $item->getVariacao();
        $produto = $item->getProduto();
        $preco = $item->getPrecoCentavos();
        $quantidade = (int) $item->getQuantidade();

        $itemPedido = new ModelItem();
        $itemPedido->setIdVariacao((int) $variacao->getId());
        $itemPedido->setIdProduto((int) $produto->getId());
        $itemPedido->setProduto($produto->getNome());
        $itemPedido->setSku($produto->getSku());
        $itemPedido->setCor($variacao->getCor()->getNome());
        $itemPedido->setHex($variacao->getCor()->getHex());
        $itemPedido->setTamanho($variacao->getTamanho()->getNome());
        $itemPedido->setCapa($produto->getArquivoCapa());
        $itemPedido->setPreco(Dinheiro::paraTexto($preco));
        $itemPedido->setPrecoNormal(Dinheiro::paraTexto($item->getPrecoNormalCentavos()));
        $itemPedido->setQuantidade($quantidade);
        $itemPedido->setSubtotal(Dinheiro::paraTexto(Dinheiro::multiplicar($preco, $quantidade)));
        return $itemPedido;
    }

    /**
     * Relê o pedido recém-gravado (datas preenchidas pelo banco); se a leitura falhar, devolve o que foi gravado.
     */
    private function recarregar($pedido) {
        $persistencia = new PersistenciaPedido();
        $gravado = $persistencia->getById($pedido->getId());
        if ($gravado === null || $persistencia->carregarItens([$gravado]) === null) {
            return $pedido;
        }
        return $gravado;
    }

    private function responderPedido($pedido, $status) {
        $persistencia = new PersistenciaPedido();
        if ($persistencia->carregarItens([$pedido]) === null || !$this->carregarDevolucao($pedido, false)) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($pedido, $status);
    }

    /**
     * Preenche a devolução do pedido (null se não tem); interno mostra também a observação da avaliação (painel). false se
     * deu erro no banco.
     */
    private function carregarDevolucao($pedido, $interno) {
        $persistencia = new PersistenciaDevolucao();
        $devolucao = $persistencia->getByPedido($pedido->getId());
        if ($devolucao === null && $persistencia->isErro()) {
            return false;
        }
        if ($devolucao !== null) {
            $devolucao->setInterno($interno);
        }
        $pedido->setDevolucao($devolucao);
        return true;
    }

}
