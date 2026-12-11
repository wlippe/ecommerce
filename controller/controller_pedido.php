<?php

namespace Controller;

use Model\ModelAuditoria;
use Model\ModelCotacao;
use Model\ModelDevolucao;
use Model\ModelEstoque;
use Model\ModelEvento;
use Model\ModelFuncionalidade;
use Model\ModelFoto;
use Model\ModelHistorico;
use Model\ModelItem;
use Model\ModelNotificacao;
use Model\ModelPagamento;
use Model\ModelPagina;
use Model\ModelPedido;
use Model\ModelRecebimento;
use Model\ModelReserva;
use Model\ModelResgate;
use Model\ModelSolicitacao;
use Model\ModelTransportadora;
use Persistencia\PersistenciaCarrinho;
use Persistencia\PersistenciaConta;
use Persistencia\PersistenciaCor;
use Persistencia\PersistenciaAvaliacao;
use Persistencia\PersistenciaCupom;
use Persistencia\PersistenciaDevolucao;
use Persistencia\PersistenciaEntrega;
use Persistencia\PersistenciaEstoque;
use Persistencia\PersistenciaEvento;
use Persistencia\PersistenciaFoto;
use Persistencia\PersistenciaFuncionalidade;
use Persistencia\PersistenciaHistorico;
use Persistencia\PersistenciaItem;
use Persistencia\PersistenciaNotificacao;
use Persistencia\PersistenciaPagamento;
use Persistencia\PersistenciaPagina;
use Persistencia\PersistenciaPedido;
use Persistencia\PersistenciaRastreio;
use Persistencia\PersistenciaRecebimento;
use Persistencia\PersistenciaReserva;
use Persistencia\PersistenciaResgate;
use Persistencia\PersistenciaSolicitacao;
use Persistencia\PersistenciaTamanho;
use Persistencia\PersistenciaUsuario;
use Persistencia\PersistenciaVariacao;
use Throwable;
use Utils\Ambiente;
use Utils\Conexao;
use Utils\Csv;
use Utils\DateUtils;
use Utils\Dinheiro;
use Utils\HttpStatus;
use Utils\Log;
use Utils\MercadoPago;
use Utils\Sanitizacao;
use Utils\Upload;
use Utils\Validate;

/**
 * Pedido do cliente logado com e-mail confirmado: lê o carrinho da conta, recalcula preços e frete no servidor e, numa
 * transação com as variações travadas, grava a fotografia do pedido (com o meio de pagamento e a conta PIX) e dos itens e
 * reserva o estoque por 2 h e abre a linha do tempo (historico). O cliente só vê os próprios pedidos; o painel (administrador)
 * lista, detalha e muda a situação (ações da máquina de estados, sempre pedido travado → variações, por transição
 * condicional) e expira os vencidos sem tarefa agendada. O arrependimento (desistência da compra, E15) do cliente cria a
 * devolução com o recibo; o painel a conduz (receber, avaliar os itens, recusar) pelas mesmas ações.
 * PIX automático (E22/E23): a cobrança é criada no provedor depois do commit e confirmada pelo webhook do Mercado Pago, pelo
 * botão "Consultar pagamento" do painel ou pela tela do cliente (conciliação), sempre relendo a order no provedor.
 * Cartão (E25): o criar recebe o token de uso único do Card Payment Brick, grava o pedido e a cobrança e, depois do commit,
 * cria a order com o token (nunca gravado nem registrado); recusado, o cliente tenta outro cartão no mesmo pedido (pagarCartao).
 * Estorno (E26): no PIX automático e no cartão aprovados, estornar pede o reembolso ao Mercado Pago depois do commit e o
 * webhook ou a consulta confirmam o estornado (autor Sistema); no PIX manual o estorno continua feito à mão.
 * Estende o ControllerFrete para cotar de novo com a mesma lógica da tela do carrinho.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ControllerPedido extends ControllerFrete {

    const MENSAGEM_NAO_VERIFICADO = "Confirme seu e-mail para finalizar a compra.";
    const MENSAGEM_FRETE = "Calcule o frete novamente.";
    const MENSAGEM_CARRINHO_VAZIA = "Seu carrinho está vazio.";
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
        "Subtotal sem desconto", "Desconto", "Promoções", "Cupom", "Frete", "Total", "Rastreio", "Nota fiscal"];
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
    const MENSAGEM_PIX_TIPO = "Este pedido não é pago pelo PIX automático.";
    const MENSAGEM_PIX_SITUACAO = "Este pedido não está mais aguardando o pagamento.";
    const MENSAGEM_PIX_SEM_COBRANCA = "Não há PIX para este pedido. Fale com a loja.";
    const MENSAGEM_PIX_ENCERRADO = "O PIX deste pedido não pode mais ser gerado.";
    const MENSAGEM_PIX_INDISPONIVEL = "Não foi possível gerar o PIX agora. Tente novamente em instantes.";
    const MENSAGEM_PAGAMENTO_NAO_ENCONTRADO = "Pagamento não encontrado.";
    // Conciliação do PIX automático (webhook, painel e tela do cliente).
    const MENSAGEM_WEBHOOK_ASSINATURA = "Assinatura inválida.";
    const MENSAGEM_WEBHOOK_ERRO = "Não foi possível processar a notificação agora.";
    const MENSAGEM_CONSULTA_SEM_COBRANCA = "Não há PIX ativo no Mercado Pago para consultar neste pedido.";
    const MENSAGEM_CONSULTA_RECENTE = "O pagamento foi consultado há instantes. Aguarde alguns segundos.";
    const MENSAGEM_CONSULTA_INDISPONIVEL = "Não foi possível consultar o Mercado Pago agora. Tente novamente em instantes.";
    const DESCRICAO_PAGO_CANCELADO = "PIX aprovado no Mercado Pago depois do cancelamento; pedido não reaberto, estorno pendente";
    // Estorno pelo Mercado Pago (E26).
    const DESCRICAO_ESTORNO_SOLICITADO = "Estorno solicitado ao Mercado Pago";
    const DESCRICAO_ESTORNO_FALHA = "Não foi possível pedir o estorno ao Mercado Pago; tente novamente";
    const DESCRICAO_ESTORNO_CONFIRMADO = "Estorno confirmado pelo Mercado Pago";
    const DESCRICAO_ESTORNO_FORA = "Estorno feito no Mercado Pago fora do painel; confira o pedido";
    const DESCRICAO_ESTORNO_MANUAL = "Estorno do pagamento feito";
    const MENSAGEM_ESTORNO_INDISPONIVEL = "O Mercado Pago não está configurado; não é possível pedir o estorno agora.";
    const TIPOS_WEBHOOK = ["order", "orders"];
    // Resultado de associarOrder (webhook de order que a loja não tem gravada).
    const ASSOCIACAO_FEITA = 1;
    const ASSOCIACAO_IGNORADA = 2;
    const ASSOCIACAO_ERRO = 3;
    const PREFIXO_ACAO_WEBHOOK = "order.";
    // Cartão (E25).
    const MENSAGEM_CARTAO = "Preencha os dados do cartão de novo.";
    const MENSAGEM_CARTAO_TIPO = "Este pedido não é pago com cartão.";
    const MENSAGEM_CARTAO_ATIVO = "Já há um pagamento com cartão em andamento neste pedido. Aguarde a resposta.";
    const MENSAGEM_CARTAO_VALOR = "O valor do pedido mudou. Recarregue a página para conferir o total.";
    const MENSAGEM_CARTAO_DEBITO = "No débito o pagamento é à vista (1 parcela).";
    const MENSAGEM_CARTAO_INDISPONIVEL = "O pagamento com cartão está indisponível no momento. Tente novamente em instantes.";
    const DOCUMENTOS_PAGADOR = ["CPF" => 11, "CNPJ" => 14];

    // A última gravação bateu na chave única (id_usuario, chave): outra requisição com a mesma chave criou o pedido.
    private $duplicado = false;
    private $aceitou = false;

    // Cupom (E52): o id conferido antes da transação (travado e conferido de novo dentro dela) e o frete cotado em centavos (o
    // frete grátis zera o do pedido; a repetição por deadlock recalcula a partir deste).
    private $idCupom = null;
    private $freteCentavos = 0;

    // E-mail "pedido recebido" gravado na transação do pedido; só é enviado depois do commit.
    private $notificacao = null;

    // Cobrança do PIX automático ou do cartão gravada na transação do pedido (situação criando); o provedor é chamado depois do commit.
    private $pagamento = null;

    // Cartão: os dados do Brick lidos da entrada (token só em memória, ModelPagamento sem id) e o meio de pagamento conferido.
    private $cartao = null;
    private $recebimento = null;

    // E-mails gravados nas transações desta requisição (pedido, ações do painel, expiração); enviados depois da resposta.
    protected $notificacoes = [];

    // Cobranças do PIX automático encerradas nas transações desta requisição (expiração, cancelamento): a order é cancelada no
    // provedor depois do commit e da resposta.
    private $cancelamentos = [];

    // Pedidos expirados por esta instância (E56: o resumo da tarefa agendada).
    private $totalExpirados = 0;

    // Estorno pelo Mercado Pago (E26): cobranças marcadas como "solicitando" na transação da ação, pedidas no provedor depois do
    // commit e antes da resposta; e o valor e o modo do estorno da ação, para a auditoria.
    private $estornos = [];
    private $estornoCentavos = null;
    private $estornoAutomatico = false;

    // O arrependimento da requisição criou a devolução (201) ou já existia (200).
    private $devolucaoCriada = false;

    // Filtros do painel lidos da query string por lerFiltros (situação, período e só com devolução).
    private $filtroSituacao = null;
    private $filtroDe = null;
    private $filtroAte = null;
    private $filtroDevolucao = false;
    private $filtroDevolucaoSituacao = null;
    private $filtroDevolucaoTipo = null;

    /** GET: pedidos do cliente logado, do mais novo para o mais antigo, com os itens. */
    public function listar() {
        $persistencia = new PersistenciaPedido();
        $pedidos = $persistencia->carregarItens($persistencia->getByUsuario($this->getIdUsuarioLogado()));
        if ($pedidos === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($pedidos);
    }

    /** GET ?id=N: um pedido do cliente logado com os itens; de outro cliente responde 404, igual ao inexistente. */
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
     * Painel, GET: pedidos de todos os clientes, paginados no servidor, com busca (número, nome ou e-mail) e filtros de situação,
     * devolução em aberto e período de/ate (ate inclusive); sem ordem pedida, do mais novo ao mais antigo.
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
        $persistencia->filtrarDevolucao($this->filtroDevolucaoSituacao, $this->filtroDevolucaoTipo);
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
     * Painel, GET: baixa em CSV os pedidos dos mesmos filtros e ordem da lista, sem paginação e sem CPF; acima de LIMITE_CSV responde 422
     * e a exportação fica na auditoria (só os filtros usados).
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
        $persistencia->filtrarDevolucao($this->filtroDevolucaoSituacao, $this->filtroDevolucaoTipo);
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

    /** Células de um pedido no CSV, na ordem de COLUNAS_CSV (valores em reais como número, datas dd/mm/aaaa hh:mm; sem CPF nem endereço completo). */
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
            Dinheiro::paraDecimal(Dinheiro::paraCentavos($pedido->getDesconto()) + Dinheiro::paraCentavos($pedido->getPromocaoDesconto())
                + Dinheiro::paraCentavos($pedido->getCupomDesconto()) + Dinheiro::paraCentavos($pedido->getDescontoPagamento())),
            $pedido->getPromocaoNome(),
            $pedido->getCupom(),
            $this->getValorCsv($pedido->getFrete()),
            $this->getValorCsv($pedido->getTotal()),
            $pedido->getRastreio(),
            $pedido->getNotaNumero()
        ];
    }

    /** Valor decimal do banco ("123.45") em reais como float; o Csv escreve sempre com duas casas e vírgula. */
    private function getValorCsv($valor) {
        return (float) Dinheiro::paraDecimal(Dinheiro::paraCentavos($valor));
    }

    /** Lê da query string os filtros da lista do painel para as propriedades filtro*; valor inválido vira erro no Validate. */
    private function lerFiltros($validate) {
        $this->filtroSituacao = $this->lerSituacaoFiltro($validate);
        $this->filtroDe = $this->lerDataFiltro("de", $validate);
        $this->filtroAte = $this->lerDataFiltro("ate", $validate);
        $this->filtroDevolucao = $this->getQueryTexto("devolucao") === "1";
        $this->filtroDevolucaoSituacao = $this->lerFiltroDevolucao("devolucao_situacao", ModelDevolucao::SITUACOES, $validate);
        $this->filtroDevolucaoTipo = $this->lerFiltroDevolucao("devolucao_tipo", ModelDevolucao::TIPOS, $validate);
        if ($this->filtroDe !== null && $this->filtroAte !== null && $this->filtroDe > $this->filtroAte) {
            $validate->addError("ate", self::MENSAGEM_PERIODO);
        }
    }

    /** Filtro numérico da devolução (situação ou tipo, E45) da query string; fora da lista vira erro no Validate. */
    private function lerFiltroDevolucao($nome, $opcoes, $validate) {
        $valor = $this->getQueryInteiro($nome);
        if ($this->getQueryTexto($nome) === null) {
            return null;
        }
        if ($valor === null || !isset($opcoes[$valor])) {
            $validate->addError($nome, "Filtro inválido.");
            return null;
        }
        return $valor;
    }

    /** Painel, GET ?id=N: o pedido completo pela fotografia (CPF mascarado) com linha do tempo e e-mails; nada é relido dos cadastros. */
    public function detalharPainel() {
        $id = $this->getQueryInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_PEDIDO_NAO_ENCONTRADO);
            return;
        }
        $this->responderDetalhePainel($id);
    }

    /** Responde o pedido completo do painel (linha do tempo, e-mails e ações permitidas agora), ou 404. */
    protected function responderDetalhePainel($id) {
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
            || !$this->carregarDevolucao($pedido, true) || !$this->carregarEntrega($pedido, true)) {
            $this->responderErroInterno();
            return;
        }
        $pedido->setHistorico($historico);
        $pedido->setNotificacoes($notificacoes);
        $pedido->setComAcoes(true);
        // Custo e margem por item só aqui, no detalhe do painel (E64); o cliente nunca recebe.
        foreach ($pedido->getItens() as $item) {
            $item->setComCusto(true);
        }
        if ($pedido->isMercadoPago()) {
            $persistenciaPagamento = new PersistenciaPagamento();
            $cobranca = $persistenciaPagamento->getByPedido($id);
            if ($cobranca === null && $persistenciaPagamento->isErro()) {
                $this->responderErroInterno();
                return;
            }
            if ($cobranca !== null) {
                $pedido->setCobranca($cobranca->setPainel(true));
            }
        }
        $this->responderSucesso($pedido);
    }

    /** Situação do filtro do painel (query "situacao", número de ModelPedido::SITUACOES); fora da lista vira erro no Validate. */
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

    /** Data do filtro (query "de" ou "ate", AAAA-MM-DD); inexistente ou em outro formato vira erro no Validate. */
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

    /** POST: cria o pedido do cliente logado (mesma chave devolve o já criado, 200; senão 201); expira antes os vencidos e envia os e-mails depois da resposta. */
    public function criar() {
        $this->expirarVencidos();
        $this->gravarPedido();
        $this->enviarNotificacoes();
    }

    /** Fluxo do criar: valida a entrada, cota o frete, grava numa transação (com repetição em deadlock), cobra no provedor e responde. */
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

        // Conferência antes do carrinho e da cotação; a fotografia definitiva é relida dentro da transação.
        $recebimento = $this->aplicarRecebimento($pedido, $validate);
        if ($recebimento === null) {
            $this->responderErroInterno();
            return;
        }
        if (!$recebimento) {
            $this->responderErroValidacao($validate);
            return;
        }
        // Cartão: o token do Brick é conferido aqui (formato, parcelas); as parcelas e o valor, com o total, na transação.
        $this->cartao = null;
        if ($pedido->isCartao()) {
            $this->cartao = $this->lerCartao($validate);
            if (!$validate->check()) {
                $this->responderErroValidacao($validate);
                return;
            }
        }

        $donoCarrinho = $this->getDonoCarrinho();
        $itens = $this->carregarCarrinho($donoCarrinho);
        if ($itens === null) {
            $this->responderErroInterno();
            return;
        }
        if (count($itens) === 0) {
            $validate->addError("carrinho", self::MENSAGEM_CARRINHO_VAZIA);
            $this->responderErroValidacao($validate);
            return;
        }
        // Conferência antes da cotação (a definitiva é na transação, com as variações travadas).
        $this->conferirItens($itens, $validate);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }
        // Cupom (E52): conferido aqui para errar cedo; a conferência que vale é a da transação, com o cupom travado.
        $cupomConferido = $this->lerCupom($pedido, $itens, $validate);
        if ($cupomConferido === null) {
            $this->responderErroInterno();
            return;
        }
        if (!$cupomConferido) {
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
        $this->freteCentavos = Dinheiro::paraCentavos($pedido->getFrete());

        $gravado = null;
        for ($tentativa = 1; $tentativa <= self::TENTATIVAS && $gravado === null; $tentativa++) {
            $validate = new Validate();
            $gravado = $this->gravar($pedido, $itens, $donoCarrinho, $validate);
            if ($gravado === null && !Conexao::isDeadlock()) {
                break;
            }
        }

        if ($gravado !== null) {
            // O e-mail "pedido recebido" vai antes do PAGO que a aprovação do cartão pode gravar agora.
            $this->notificacoes[] = $this->notificacao;
            // PIX automático e cartão: o pedido já está gravado; chama o provedor (fora de transação, tempo curto) antes de responder.
            $cobranca = null;
            if ($this->pagamento !== null && $gravado->isCartao()) {
                $cobranca = $this->cobrarCartao($this->pagamento, $gravado);
            } else if ($this->pagamento !== null) {
                $this->gerarPix($this->pagamento, $gravado);
            }
            $this->limparCartao();
            $relido = $this->recarregar($gravado);
            if ($cobranca !== null) {
                $relido->setCobranca($cobranca->setPedidoSituacao($relido->getSituacaoAtual()));
            }
            $this->responderCriado($relido);
            return;
        }
        $this->limparCartao();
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

    /** Cartão: lê os campos do Brick num ModelPagamento sem id; erro de formato vai ao Validate em "cartao" e token e documento nunca vão ao Log. */
    private function lerCartao($validate) {
        $token = $this->getRequest()->getParametro("cartao_token");
        $bandeira = $this->getTexto("cartao_bandeira");
        if ($bandeira !== null) {
            $bandeira = strtolower($bandeira);
        }
        $tipo = $this->getTexto("cartao_tipo");
        if ($tipo === null) {
            $tipo = ModelPagamento::TIPO_CREDITO;
        }
        $parcelas = $this->getInteiro("cartao_parcelas");
        $final = Sanitizacao::digitos($this->getRequest()->getParametro("cartao_final"));
        $documentoTipo = $this->getTexto("cartao_documento_tipo");
        if ($documentoTipo !== null) {
            $documentoTipo = strtoupper($documentoTipo);
        }
        $documento = Sanitizacao::digitos($this->getRequest()->getParametro("cartao_documento"));

        if (!MercadoPago::isTokenCartaoValido($token) || !ModelPagamento::isBandeiraValida($bandeira)
            || ($tipo !== ModelPagamento::TIPO_CREDITO && $tipo !== ModelPagamento::TIPO_DEBITO)
            || $parcelas === null || $parcelas < ModelRecebimento::PARCELAS_MINIMAS || $parcelas > ModelRecebimento::PARCELAS_MAXIMAS) {
            $validate->addError("cartao", self::MENSAGEM_CARTAO);
        } else if ($tipo === ModelPagamento::TIPO_DEBITO && $parcelas !== 1) {
            $validate->addError("cartao", self::MENSAGEM_CARTAO_DEBITO);
        }

        $cartao = new ModelPagamento();
        $cartao->setToken($token);
        $cartao->setBandeira($bandeira);
        $cartao->setTipoCartao($tipo);
        $cartao->setParcelas($parcelas);
        $cartao->setFinalCartao(null);
        if ($final !== null && preg_match("/^[0-9]{4}$/", $final) === 1) {
            $cartao->setFinalCartao($final);
        }
        // O documento só vai ao provedor (identificação do pagador) e só no tamanho do tipo informado.
        if ($documentoTipo !== null && isset(self::DOCUMENTOS_PAGADOR[$documentoTipo]) && $documento !== null
            && strlen($documento) === self::DOCUMENTOS_PAGADOR[$documentoTipo]) {
            $cartao->setDocumentoTipo($documentoTipo);
            $cartao->setDocumento($documento);
        }
        $valor = $this->getDecimal("cartao_valor");
        $cartao->setValor(null);
        if ($valor !== null) {
            $cartao->setValor(Dinheiro::paraTexto((int) round($valor * 100)));
        }
        return $cartao;
    }

    /** Cartão: confere que as parcelas cabem no limite do meio e que o valor mostrado pelo Brick é o total; erro no Validate em "cartao". */
    private function conferirCartao($cartao, $recebimento, $totalCentavos, $validate) {
        $permitidas = $recebimento->getParcelasPermitidas($totalCentavos);
        if ($cartao->getValor() !== null && Dinheiro::paraCentavos($cartao->getValor()) !== (int) $totalCentavos) {
            $validate->addError("cartao", self::MENSAGEM_CARTAO_VALOR);
        } else if ((int) $cartao->getParcelas() > $permitidas) {
            $validate->addError("cartao", "Escolha até " . $permitidas . " parcela(s) para este valor.");
        }
        return $validate->check();
    }

    /** Apaga da memória o token e o documento do pagador (depois da chamada ao provedor ou de uma recusa). */
    private function limparCartao() {
        if ($this->cartao !== null) {
            $this->cartao->limparDadosCartao();
        }
        if ($this->pagamento !== null) {
            $this->pagamento->limparDadosCartao();
        }
        $this->cartao = null;
    }

    /** Lê e valida a entrada num ModelPedido (comprador e, fora da retirada, endereço); o CPF nunca vai para o Log nem para mensagens. */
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

    /** Lê e valida o endereço de entrega (CEP, logradouro, número, bairro, cidade, UF) no pedido; erros vão ao Validate. */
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

    /** Confere o meio de pagamento (ativo; PIX manual com conta ativa) e copia sua fotografia para o pedido; false com erro no Validate, null se deu erro no banco. */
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
        $funcionalidade = new PersistenciaFuncionalidade();
        if ($recebimento === null || !$recebimento->isDisponivel($conta) || !$funcionalidade->isPagamentoAtivo($recebimento->getTipo())) {
            $validate->addError("recebimento", self::MENSAGEM_RECEBIMENTO);
            return false;
        }
        $pedido->aplicarRecebimento($recebimento, $conta);
        $this->recebimento = $recebimento;
        return true;
    }

    /** Confere que cada item está à venda e com disponível suficiente; o que faltar vira erro "item-<id da variação>" no Validate. */
    private function conferirItens($itens, $validate) {
        foreach ($itens as $item) {
            if (!$item->isDisponivel()) {
                $validate->addError("item-" . (int) $item->getIdVariacao(), $this->getMensagemItem($item));
            }
        }
    }

    /** Mensagem do item que não pode ser comprado: nome, cor, tamanho e quanto há. */
    private function getMensagemItem($item) {
        $variacao = $item->getVariacao();
        $produto = $item->getProduto();
        if ($variacao === null || $produto === null || $variacao->getCor() === null || $variacao->getTamanho() === null) {
            return "Um item do carrinho não está mais disponível. Remova-o para continuar.";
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
        return $descricao . ": só há " . $disponivel . $unidades . " (no carrinho: " . (int) $item->getQuantidade() . ").";
    }

    /** Cota de novo e acha a opção pelo código da tela; não achou ou API fora = erro "Calcule o frete novamente."; null sem erro é falha no banco. */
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

    /** Copia a opção de frete para a fotografia do pedido. */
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
     * Numa transação trava as variações (id crescente), relê meio, produto, preço e reservado e grava pedido, itens e reservas; null com erro no Validate,
     * chave repetida (duplicado) ou deadlock (Conexao::isDeadlock).
     */
    private function gravar($pedido, $itens, $donoCarrinho, $validate) {
        $this->duplicado = false;
        $this->notificacao = null;
        $this->pagamento = null;
        if (!Conexao::iniciarTransacao()) {
            return null;
        }

        try {
            $ids = [];
            foreach ($itens as $item) {
                $ids[] = (int) $item->getIdVariacao();
            }
            $persistenciaVariacao = new PersistenciaVariacao();
            $persistenciaCarrinho = new PersistenciaCarrinho();
            // Ordem fixa das travas: usuário (exclusão da conta e criação do pedido não se cruzam) → variações → cupom.
            $conta = $this->travarConta($pedido->getIdUsuario(), $validate);
            $travadas = null;
            if ($conta) {
                $travadas = $persistenciaVariacao->bloquear($ids);
            }
            // A trava das variações vem antes de qualquer outra leitura: assim o reservado lido depois já inclui o que outra compra gravou.
            // Duplo envio com a mesma chave: o primeiro já gravou enquanto este esperava a trava.
            if ($travadas !== null && $this->isChaveGravada($pedido)) {
                $travadas = null;
            }
            // O meio de pagamento é relido aqui: a fotografia é a da conta no momento da gravação.
            if ($travadas !== null && $this->aplicarRecebimento($pedido, $validate) !== true) {
                $travadas = null;
            }
            if ($travadas !== null && $persistenciaCarrinho->carregarRelacionamentos($itens) !== null) {
                $this->conferirItens($itens, $validate);
                // Ordem fixa das travas: variações (id crescente) e depois o cupom.
                if ($validate->check() && $this->travarCupom($pedido, $itens, $validate) && $this->gravarDados($pedido, $itens, $donoCarrinho, $validate) && Conexao::confirmarTransacao()) {
                    return $pedido;
                }
            }
        } catch (Throwable $ex) {
            Log::erro("Erro ao gravar o pedido", $ex);
        }

        Conexao::desfazerTransacao();
        return null;
    }

    /** Na transação do pedido, trava a linha do usuário e recusa conta excluída ou desativada (422 em "conta"); false com o motivo ou se deu erro. */
    private function travarConta($idUsuario, $validate) {
        $persistencia = new PersistenciaUsuario();
        $usuario = $persistencia->bloquearPorId($idUsuario);
        if ($usuario === null) {
            return false;
        }
        if ($usuario->isExcluido() || !$usuario->isAtivo()) {
            $validate->addError("conta", "Sua conta não pode fazer compras.");
            return false;
        }
        return true;
    }

    /** Cupom (E52), fora da transação: confere as regras sobre a sacola (422 em "cupom") e guarda o id para a trava; true sem cupom ou conferido, null se deu erro no banco. */
    private function lerCupom($pedido, $itens, $validate) {
        $this->idCupom = null;
        $pedido->aplicarCupom(null);
        $controllerCupom = new ControllerCupom();
        $codigo = $controllerCupom->lerCodigo("cupom");
        if ($codigo === null) {
            return true;
        }
        // F03: com a funcionalidade desligada o cupom é recusado (422 em "cupom"), para o total da tela não divergir do pedido
        $funcionalidade = new PersistenciaFuncionalidade();
        if (!$funcionalidade->isAtiva(ModelFuncionalidade::CHAVE_CUPONS)) {
            $validate->addError("cupom", "Cupons indisponíveis no momento.");
            return false;
        }
        $cupom = $controllerCupom->buscar($codigo, $validate);
        if ($cupom === null && $validate->check()) {
            return null;
        }
        if ($cupom === null) {
            return false;
        }
        $conferido = $this->conferirCupom($controllerCupom, $cupom, $pedido, $itens, false, $validate);
        if ($conferido === true) {
            $this->idCupom = (int) $cupom->getId();
        }
        return $conferido;
    }

    /** Na transação, depois das variações (ordem fixa das travas): trava o cupom, reconfere com os usos contados com trava e o aplica ao pedido; false com o motivo ou se deu erro. */
    private function travarCupom($pedido, $itens, $validate) {
        $pedido->aplicarCupom(null);
        if ($this->idCupom === null) {
            return true;
        }
        $persistencia = new PersistenciaCupom();
        $cupom = $persistencia->bloquear($this->idCupom);
        if ($cupom === null) {
            if (!$persistencia->isErro()) {
                $validate->addError(ControllerCupom::CAMPO, ControllerCupom::MENSAGEM_NAO_ENCONTRADO);
            }
            return false;
        }
        $controllerCupom = new ControllerCupom();
        if ($this->conferirCupom($controllerCupom, $cupom, $pedido, $itens, true, $validate) !== true) {
            return false;
        }
        $pedido->aplicarCupom($cupom);
        return true;
    }

    /** Confere o cupom para os itens (preços normais e cobrados em centavos, já com promoções) e o cliente do pedido; null se deu erro no banco. */
    private function conferirCupom($controllerCupom, $cupom, $pedido, $itens, $travar, $validate) {
        $controllerPromocao = new ControllerPromocao();
        $desconto = $controllerPromocao->aplicar($itens);
        if ($desconto === null) {
            return null;
        }
        $bruto = 0;
        $cobrado = 0;
        foreach ($itens as $item) {
            $bruto += $item->getSubtotalNormalCentavos();
            $cobrado += $item->getSubtotalCentavos();
        }
        $cobrado -= $desconto->getTotalCentavos();
        return $controllerCupom->conferir($cupom, $pedido->getIdUsuario(), $bruto, $cobrado, $travar, $validate);
    }

    /** Grava o uso do cupom (resgate ativo, com o benefício da compra) na transação do pedido; sem cupom, nada. */
    private function gravarResgate($pedido) {
        if ($this->idCupom === null || $pedido->getCupom() === null) {
            return true;
        }
        $resgate = new ModelResgate();
        $resgate->setIdCupom($this->idCupom)->setIdPedido((int) $pedido->getId())->setIdUsuario((int) $pedido->getIdUsuario());
        $resgate->setDesconto(Dinheiro::paraTexto($pedido->getBeneficioCupomCentavos()));
        $persistencia = new PersistenciaResgate();
        return $persistencia->insere($resgate) !== null;
    }

    /** Com as variações travadas, confere de novo se a chave virou pedido (marca duplicado); erro no banco interrompe a gravação. */
    private function isChaveGravada($pedido) {
        $persistencia = new PersistenciaPedido();
        $existente = $persistencia->getByUsuarioChave($pedido->getIdUsuario(), $pedido->getChave());
        if ($existente !== null) {
            $this->duplicado = true;
            return true;
        }
        return $persistencia->isErro();
    }

    /** Insere pedido (totais recalculados em centavos), itens (fotografia), reservas e cobrança, e tira os itens da sacola; false se algo falhou (quem chamou desfaz). */
    private function gravarDados($pedido, $itens, $donoCarrinho, $validate) {
        $expiraEm = DateUtils::currentDateTimeMaisMinutos($pedido->getMinutosReserva());
        $itensPedido = [];
        foreach ($itens as $item) {
            $itensPedido[] = $this->montarItem($item);
        }
        $pedido->setItens($itensPedido);
        // Promoções automáticas (E53): lidas e calculadas aqui, com as variações travadas; calcularTotais grava o desconto por item.
        $controllerPromocao = new ControllerPromocao();
        $desconto = $controllerPromocao->aplicar($itens);
        if ($desconto === null) {
            return false;
        }
        $pedido->aplicarPromocoes($desconto);
        $pedido->calcularTotais($this->freteCentavos);
        // Cartão: parcelas e valor do Brick conferidos com o total recalculado agora (o meio foi relido nesta transação).
        if ($pedido->isCartao() && ($this->cartao === null
            || !$this->conferirCartao($this->cartao, $this->recebimento, Dinheiro::paraCentavos($pedido->getTotal()), $validate))) {
            return false;
        }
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
        if (!$this->gravarResgate($pedido)) {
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

        if ($pedido->isMercadoPago() && !$this->gravarCobranca($pedido)) {
            return false;
        }

        $persistenciaCarrinho = new PersistenciaCarrinho();
        return $persistenciaCarrinho->removerItens($donoCarrinho, $idsVariacao);
    }

    /** PIX automático ou cartão: grava a cobrança (situação criando) na transação do pedido, com a idempotência e o valor total; o token do cartão fica só em memória. */
    private function gravarCobranca($pedido) {
        $pagamento = $this->montarCobranca($pedido, $this->cartao);
        $persistencia = new PersistenciaPagamento();
        if ($persistencia->insere($pagamento) === null) {
            return false;
        }
        // Relida para trazer o criado_em: a validade no provedor sai da diferença até o prazo do pedido.
        $relido = $persistencia->getById($pagamento->getId());
        if ($relido === null) {
            return false;
        }
        if ($this->cartao !== null) {
            $relido->setToken($this->cartao->getToken())->setTipoCartao($this->cartao->getTipoCartao())
                ->setDocumentoTipo($this->cartao->getDocumentoTipo())->setDocumento($this->cartao->getDocumento());
        }
        $this->pagamento = $relido;
        return true;
    }

    /** Cobrança nova do pedido (situação criando, idempotência nova); com $cartao copia bandeira, parcelas e final. */
    private function montarCobranca($pedido, $cartao) {
        $pagamento = new ModelPagamento();
        $pagamento->setIdPedido((int) $pedido->getId());
        $pagamento->setProvedor(ModelPagamento::PROVEDOR_MERCADO_PAGO);
        $pagamento->setIdempotencia(ModelPagamento::gerarIdempotencia());
        $pagamento->setSituacao(ModelPagamento::SITUACAO_CRIANDO);
        $pagamento->setValor($pedido->getTotal());
        $pagamento->setExpiraEm($pedido->getExpiraEm());
        if ($cartao !== null) {
            $pagamento->setBandeira($cartao->getBandeira());
            $pagamento->setParcelas((int) $cartao->getParcelas());
            $pagamento->setFinalCartao($cartao->getFinalCartao());
        }
        return $pagamento;
    }

    /**
     * Cartão, depois do commit: cria a order com o token e grava o resultado (aprovado confirma o pedido, em análise aguarda, recusado encerra a cobrança,
     * sem resposta fica em FALHA até o webhook); apaga o token e devolve a cobrança relida (null se deu erro no banco).
     */
    private function cobrarCartao($pagamento, $pedido) {
        $mercadoPago = new MercadoPago();
        $resposta = $mercadoPago->criarCartao($pagamento, $pedido->getEmail());
        $pagamento->limparDadosCartao();
        $novo = clone $pagamento;
        $novo->setSituacao(ModelPagamento::SITUACAO_FALHA);
        $aprovado = false;
        if ($resposta !== null) {
            $novo->setExterno($resposta->getExterno());
            $novo->setMotivo($resposta->getMotivo());
            $novo->setSituacao($resposta->getSituacaoProvedor());
            if ($resposta->getSituacaoProvedor() === ModelPagamento::SITUACAO_APROVADO) {
                // A aprovação (cobrança e pedido) é feita junto, na transação da confirmação.
                $novo->setSituacao(ModelPagamento::SITUACAO_AGUARDANDO);
                $aprovado = true;
            }
        }
        $persistencia = new PersistenciaPagamento();
        $linhas = $persistencia->transicionar($pagamento, $novo);
        if ($linhas === 1 && $aprovado) {
            $aguardando = $persistencia->getById($pagamento->getId());
            if ($aguardando !== null) {
                $this->aprovarCobranca($aguardando);
            }
        }
        if ($linhas === 0 && $resposta !== null) {
            $this->recuperarCartaoEncerrado($pagamento->getId(), $resposta, $aprovado);
        }
        return $persistencia->getById($pagamento->getId());
    }

    /** Cobrança encerrada enquanto o provedor respondia: grava o id da order (se ainda não há) e, aprovada, confirma o pagamento; senão anota a order para cancelar lá. */
    private function recuperarCartaoEncerrado($idCobranca, $resposta, $aprovado) {
        $persistencia = new PersistenciaPagamento();
        $atual = $persistencia->getById($idCobranca);
        if ($atual === null || !$atual->isEncerrada() || $atual->getExterno() !== null
            || !ModelPagamento::isExternoValido($resposta->getExterno())) {
            return;
        }
        if ($persistencia->gravarExterno($atual->getId(), $resposta->getExterno()) !== 1) {
            return;
        }
        $atual->setExterno($resposta->getExterno());
        if ($aprovado) {
            $this->aprovarCobranca($atual);
            return;
        }
        $this->cancelamentos[] = $atual;
    }

    /**
     * Cliente, POST: "Tentar outro cartão" em pedido de cartão aguardando, com a cobrança anterior encerrada; grava a nova numa transação, cobra depois do commit e responde a cobrança.
     * 404 de outro cliente; 422 fora do cartão/aguardando, cobrança em andamento ou dados inválidos; 503 sem credencial.
     */
    public function pagarCartao() {
        $pedido = $this->lerPedidoDoCliente($this->getInteiro("id"));
        if ($pedido === null) {
            return;
        }
        $validate = new Validate();
        if (!$pedido->isCartao()) {
            $validate->addError("id", self::MENSAGEM_CARTAO_TIPO);
        } else if ($pedido->getSituacaoAtual() !== ModelPedido::SITUACAO_AGUARDANDO) {
            $validate->addError("id", self::MENSAGEM_PIX_SITUACAO);
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }
        $persistenciaRecebimento = new PersistenciaRecebimento();
        $recebimento = null;
        if ($pedido->getIdRecebimento() !== null) {
            $recebimento = $persistenciaRecebimento->getById($pedido->getIdRecebimento());
            if ($recebimento === null && $persistenciaRecebimento->isErro()) {
                $this->responderErroInterno();
                return;
            }
        }
        $funcionalidade = new PersistenciaFuncionalidade();
        if ($recebimento === null || !$recebimento->isCartao() || !$recebimento->isAtivo() || !$funcionalidade->isPagamentoAtivo($recebimento->getTipo())) {
            $validate->addError("id", self::MENSAGEM_RECEBIMENTO);
            $this->responderErroValidacao($validate);
            return;
        }
        $cartao = $this->lerCartao($validate);
        if ($validate->check()) {
            $this->conferirCartao($cartao, $recebimento, Dinheiro::paraCentavos($pedido->getTotal()), $validate);
        }
        if (!$validate->check()) {
            $cartao->limparDadosCartao();
            $this->responderErroValidacao($validate);
            return;
        }
        if (!MercadoPago::isCartaoConfigurado()) {
            $cartao->limparDadosCartao();
            $this->responderErro(self::MENSAGEM_CARTAO_INDISPONIVEL, HttpStatus::SERVICE_UNAVAILABLE);
            return;
        }

        $cobranca = $this->gravarTentativaCartao($pedido->getId(), $cartao, $validate);
        if ($cobranca === null) {
            $cartao->limparDadosCartao();
            if (!$validate->check()) {
                $this->responderErroValidacao($validate);
                return;
            }
            $this->responderErroInterno();
            return;
        }
        $cobranca->setToken($cartao->getToken())->setTipoCartao($cartao->getTipoCartao())
            ->setDocumentoTipo($cartao->getDocumentoTipo())->setDocumento($cartao->getDocumento());
        $cartao->limparDadosCartao();
        $cobranca = $this->cobrarCartao($cobranca, $pedido);
        if ($cobranca === null) {
            $this->responderErroInterno();
            return;
        }
        $relido = $this->lerPedidoDoCliente($pedido->getId());
        if ($relido === null) {
            return;
        }
        $cobranca->setPedidoSituacao($relido->getSituacaoAtual());
        $this->responderCriado($cobranca);
        $this->enviarNotificacoes();
    }

    /** Na transação: trava o pedido, confere que aguarda e que a última cobrança está encerrada (nunca duas ativas) e grava a nova; null com erro no Validate ou no banco. */
    private function gravarTentativaCartao($idPedido, $cartao, $validate) {
        if (!Conexao::iniciarTransacao()) {
            return null;
        }
        try {
            $persistenciaPedido = new PersistenciaPedido();
            $persistencia = new PersistenciaPagamento();
            $pedido = $persistenciaPedido->bloquear($idPedido);
            $anterior = null;
            if ($pedido !== null) {
                $anterior = $persistencia->getByPedido($idPedido);
            }
            if ($pedido !== null && !$persistencia->isErro()) {
                if ($pedido->getSituacaoAtual() !== ModelPedido::SITUACAO_AGUARDANDO) {
                    $validate->addError("id", self::MENSAGEM_PIX_SITUACAO);
                } else if ($anterior !== null && ($anterior->isAtiva() || $anterior->isAprovado())) {
                    $validate->addError("id", self::MENSAGEM_CARTAO_ATIVO);
                }
                $cobranca = $this->montarCobranca($pedido, $cartao);
                if ($validate->check() && $persistencia->insere($cobranca) !== null && Conexao::confirmarTransacao()) {
                    return $cobranca;
                }
            }
        } catch (Throwable $ex) {
            Log::erro("Erro ao gravar a nova tentativa de cartão do pedido " . (int) $idPedido, $ex);
        }
        Conexao::desfazerTransacao();
        return null;
    }

    /** Chama o provedor para a cobrança, fora de transação: com order já gravada só consulta, senão cria com a mesma idempotência; na falha vai a FALHA. Devolve a cobrança relida. */
    private function gerarPix($pagamento, $pedido) {
        $persistencia = new PersistenciaPagamento();
        $atual = $pagamento;
        // Falha anterior: reserva a nova tentativa (FALHA para CRIANDO); se outra requisição chegou antes, ela faz a chamada.
        if ((int) $atual->getSituacao() === ModelPagamento::SITUACAO_FALHA) {
            $criando = clone $atual;
            $criando->setSituacao(ModelPagamento::SITUACAO_CRIANDO);
            if ($persistencia->transicionar($atual, $criando) !== 1) {
                return $persistencia->getByPedido($pedido->getId());
            }
            $atual = $criando;
        }

        $mercadoPago = new MercadoPago();
        $resposta = null;
        if ($atual->getExterno() !== null) {
            $resposta = $mercadoPago->consultar($atual);
        } else {
            $resposta = $mercadoPago->criarPix($atual, $pedido->getEmail());
        }

        $novo = clone $atual;
        $novo->setSituacao(ModelPagamento::SITUACAO_FALHA);
        if ($resposta !== null) {
            $novo->setExterno($resposta->getExterno());
            if ($resposta->getCopiaCola() !== null) {
                $novo->setSituacao(ModelPagamento::SITUACAO_AGUARDANDO);
                $novo->setCopiaCola($resposta->getCopiaCola());
            }
        }
        $persistencia->transicionar($atual, $novo);
        return $persistencia->getByPedido($pedido->getId());
    }

    /**
     * Cliente, POST id: "Gerar PIX novamente" reaproveita a cobrança e a idempotência (nunca cria outra); já aguardando só devolve.
     * 404 de outro cliente; 422 fora do PIX automático ou do aguardando; 503 se o provedor falhar de novo.
     */
    public function gerarPixNovamente() {
        $pedido = $this->lerPedidoDoCliente($this->getInteiro("id"));
        if ($pedido === null) {
            return;
        }
        $validate = new Validate();
        $funcionalidade = new PersistenciaFuncionalidade();
        if (!$pedido->isPixAutomatico()) {
            $validate->addError("id", self::MENSAGEM_PIX_TIPO);
        } else if ($pedido->getSituacaoAtual() !== ModelPedido::SITUACAO_AGUARDANDO) {
            $validate->addError("id", self::MENSAGEM_PIX_SITUACAO);
        } else if (!$funcionalidade->isAtiva(ModelFuncionalidade::CHAVE_PIX_AUTOMATICO)) {
            // F03: desligado, não se cria cobrança nova no provedor (o pedido segue o prazo e expira)
            $validate->addError("id", self::MENSAGEM_RECEBIMENTO);
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }
        $persistencia = new PersistenciaPagamento();
        $pagamento = $persistencia->getByPedido($pedido->getId());
        if ($pagamento === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($pagamento === null) {
            $validate->addError("id", self::MENSAGEM_PIX_SEM_COBRANCA);
        } else if (!$pagamento->isAguardando() && !$pagamento->isRegeravel()) {
            $validate->addError("id", self::MENSAGEM_PIX_ENCERRADO);
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }
        if ($pagamento->isRegeravel()) {
            if (!MercadoPago::isConfigurado()) {
                $this->responderErro(self::MENSAGEM_PIX_INDISPONIVEL, HttpStatus::SERVICE_UNAVAILABLE);
                return;
            }
            $pagamento = $this->gerarPix($pagamento, $pedido);
            if ($pagamento === null) {
                $this->responderErroInterno();
                return;
            }
        }
        if (!$pagamento->isAguardando()) {
            $this->responderErro(self::MENSAGEM_PIX_INDISPONIVEL, HttpStatus::SERVICE_UNAVAILABLE);
            return;
        }
        $pagamento->setPedidoSituacao($pedido->getSituacaoAtual());
        $this->responderSucesso($pagamento);
    }

    /** Cliente, GET ?id=N: a cobrança do PIX automático do próprio pedido; concilia com o provedor no máximo a cada SEGUNDOS_CONSULTA por cobrança; 404 de outro cliente ou sem cobrança. */
    public function pagamento() {
        $pedido = $this->lerPedidoDoCliente($this->getQueryInteiro("id"));
        if ($pedido === null) {
            return;
        }
        $persistencia = new PersistenciaPagamento();
        $pagamento = $persistencia->getByPedido($pedido->getId());
        if ($pagamento === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($pagamento === null) {
            $this->responderNaoEncontrado(self::MENSAGEM_PAGAMENTO_NAO_ENCONTRADO);
            return;
        }
        if ($this->isConciliavel($pedido, $pagamento)
            && $persistencia->reservarConsulta($pagamento->getId(), ModelPagamento::SEGUNDOS_CONSULTA) === 1
            && $this->conciliar($pagamento, true)) {
            $relido = $this->lerPedidoDoCliente($pedido->getId());
            if ($relido === null) {
                return;
            }
            $pedido = $relido;
            $pagamento = $persistencia->getByPedido($pedido->getId());
            if ($pagamento === null) {
                $this->responderErroInterno();
                return;
            }
        }
        $pagamento->setPedidoSituacao($pedido->getSituacaoAtual());
        $this->responderSucesso($pagamento);
        $this->enviarNotificacoes();
    }

    /** Vale conferir no provedor: PIX automático configurado, cobrança ativa com order e pedido à espera do pagamento (aguardando ou expirado com pagamento pendente). */
    private function isConciliavel($pedido, $pagamento) {
        return MercadoPago::isConfigurado() && $pagamento->isConsultavel() && $pedido->isAcaoPermitida(ModelPedido::ACAO_CONFIRMAR);
    }

    /**
     * Painel, POST id: relê a order no provedor e aplica o resultado como o webhook; no máximo uma consulta a cada SEGUNDOS_CONSULTA_PAINEL.
     * Responde o detalhe; 404; 422 sem cobrança consultável; 429 consultado há instantes; 503 provedor fora ou sem credencial.
     */
    public function consultarPagamento() {
        $id = $this->getInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_PEDIDO_NAO_ENCONTRADO);
            return;
        }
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
        $validate = new Validate();
        $persistenciaPagamento = new PersistenciaPagamento();
        $cobranca = null;
        if (!$pedido->isMercadoPago()) {
            $validate->addError("id", self::MENSAGEM_PIX_TIPO);
        } else {
            $cobranca = $persistenciaPagamento->getByPedido($id);
            if ($cobranca === null && $persistenciaPagamento->isErro()) {
                $this->responderErroInterno();
                return;
            }
            if ($cobranca === null || !$cobranca->isConsultavel()) {
                $validate->addError("id", self::MENSAGEM_CONSULTA_SEM_COBRANCA);
            }
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }
        if (!MercadoPago::isConfigurado()) {
            $this->responderErro(self::MENSAGEM_CONSULTA_INDISPONIVEL, HttpStatus::SERVICE_UNAVAILABLE);
            return;
        }
        $reservada = $persistenciaPagamento->reservarConsulta($cobranca->getId(), ModelPagamento::SEGUNDOS_CONSULTA_PAINEL);
        if ($reservada === null) {
            $this->responderErroInterno();
            return;
        }
        if ($reservada !== 1) {
            $this->responderErro(self::MENSAGEM_CONSULTA_RECENTE, HttpStatus::TOO_MANY_REQUESTS);
            return;
        }
        if (!$this->conciliar($cobranca, false)) {
            $this->responderErro(self::MENSAGEM_CONSULTA_INDISPONIVEL, HttpStatus::SERVICE_UNAVAILABLE);
            return;
        }
        $this->responderDetalhePainel($id);
        $this->enviarNotificacoes();
    }

    /**
     * Webhook do Mercado Pago (público, sem sessão nem CSRF): 401 sem assinatura válida; registra o evento (idempotente) e nunca confia no corpo, relendo a order no provedor;
     * irrelevante ou desconhecida = 200; erro técnico = 503 para o provedor reenviar; e-mails e cancelamentos saem depois da resposta.
     */
    public function receberWebhook() {
        $request = $this->getRequest();
        $idRecurso = $request->getQuery("data_id");
        if (!is_string($idRecurso)) {
            $idRecurso = null;
        }
        $idRequisicao = $request->getHeader("X-Request-Id");
        $assinatura = $request->getHeader("X-Signature");
        if (!MercadoPago::isAssinaturaValida($assinatura, $idRequisicao, $idRecurso)) {
            $this->responderErro(self::MENSAGEM_WEBHOOK_ASSINATURA, HttpStatus::UNAUTHORIZED);
            return;
        }

        $evento = $this->montarEvento($idRequisicao, $idRecurso, $assinatura);
        $persistencia = new PersistenciaEvento();
        $existente = $persistencia->getByExterno($evento->getProvedor(), $evento->getExterno());
        if ($existente === null && $persistencia->isErro()) {
            $this->responderErro(self::MENSAGEM_WEBHOOK_ERRO, HttpStatus::SERVICE_UNAVAILABLE);
            return;
        }
        if ($existente !== null && $existente->isConcluido()) {
            $this->responderSucesso(null);
            return;
        }
        if ($existente !== null) {
            // Reprocessa a que ficou com erro; se outra entrega igual já está processando, o provedor tenta de novo depois.
            if (!$persistencia->iniciarTentativa($existente->getId(), $existente->getTentativas())) {
                $this->responderErro(self::MENSAGEM_WEBHOOK_ERRO, HttpStatus::SERVICE_UNAVAILABLE);
                return;
            }
            $existente->setTipo($evento->getTipo())->setRecurso($evento->getRecurso());
            $evento = $existente;
        } else if ($persistencia->insere($evento) === null) {
            $this->responderErro(self::MENSAGEM_WEBHOOK_ERRO, HttpStatus::SERVICE_UNAVAILABLE);
            return;
        }

        $situacao = $this->processarEvento($evento);
        $persistencia->concluir($evento->getId(), $situacao, $evento->getIdPagamento());
        if ($situacao === ModelEvento::SITUACAO_ERRO) {
            $this->responderErro(self::MENSAGEM_WEBHOOK_ERRO, HttpStatus::SERVICE_UNAVAILABLE);
            return;
        }
        $this->responderSucesso(null);
        $this->enviarNotificacoes();
    }

    /** Monta o registro da notificação só com identificadores do provedor; o id é o x-request-id ou, sem ele, um derivado da assinatura. */
    private function montarEvento($idRequisicao, $idRecurso, $assinatura) {
        $evento = new ModelEvento();
        $evento->setProvedor(ModelEvento::PROVEDOR_MERCADO_PAGO);
        $externo = $idRequisicao;
        if (!ModelEvento::isIdentificadorValido($externo, ModelEvento::TAMANHO_EXTERNO)) {
            $externo = "sem-id:" . substr(hash("sha256", (string) $assinatura), 0, 40);
        }
        $evento->setExterno($externo);
        if (ModelEvento::isIdentificadorValido($idRecurso, ModelEvento::TAMANHO_RECURSO)) {
            $evento->setRecurso($idRecurso);
        }
        $json = $this->getRequest()->getJson();
        $tipo = null;
        if ($json !== null && isset($json->action) && ModelEvento::isIdentificadorValido($json->action, ModelEvento::TAMANHO_TIPO)) {
            $tipo = $json->action;
        } else if ($json !== null && isset($json->type) && ModelEvento::isIdentificadorValido($json->type, ModelEvento::TAMANHO_TIPO)) {
            $tipo = $json->type;
        } else if (ModelEvento::isIdentificadorValido($this->getRequest()->getQuery("type"), ModelEvento::TAMANHO_TIPO)) {
            $tipo = $this->getRequest()->getQuery("type");
        }
        $evento->setTipo($tipo);
        return $evento;
    }

    /** Só notificações de order com id: acha a cobrança pelo id no provedor e concilia; devolve a situação do registro (processado, ignorado ou erro). */
    private function processarEvento($evento) {
        $tipo = (string) $evento->getTipo();
        $relevante = in_array($tipo, self::TIPOS_WEBHOOK, true) || str_starts_with($tipo, self::PREFIXO_ACAO_WEBHOOK);
        if (!$relevante || $evento->getRecurso() === null) {
            return ModelEvento::SITUACAO_IGNORADO;
        }
        $persistencia = new PersistenciaPagamento();
        $cobranca = $persistencia->getByExterno(ModelPagamento::PROVEDOR_MERCADO_PAGO, $evento->getRecurso());
        if ($cobranca === null && $persistencia->isErro()) {
            return ModelEvento::SITUACAO_ERRO;
        }
        if ($cobranca === null) {
            $associacao = $this->associarOrder($evento->getRecurso());
            if ($associacao === self::ASSOCIACAO_ERRO) {
                return ModelEvento::SITUACAO_ERRO;
            }
            if ($associacao === self::ASSOCIACAO_IGNORADA) {
                return ModelEvento::SITUACAO_IGNORADO;
            }
            // Relida pelo id da order: se outra requisição gravou outra order na cobrança antes, esta não é a nossa.
            $cobranca = $persistencia->getByExterno(ModelPagamento::PROVEDOR_MERCADO_PAGO, $evento->getRecurso());
            if ($cobranca === null && $persistencia->isErro()) {
                return ModelEvento::SITUACAO_ERRO;
            }
        }
        if ($cobranca === null) {
            return ModelEvento::SITUACAO_IGNORADO;
        }
        $evento->setIdPagamento((int) $cobranca->getId());
        $persistencia->reservarConsulta($cobranca->getId(), 0);
        if (!$this->conciliar($cobranca, false)) {
            return ModelEvento::SITUACAO_ERRO;
        }
        return ModelEvento::SITUACAO_PROCESSADO;
    }

    /**
     * Webhook de order não gravada aqui: lê o pedido no provedor e só grava o id na última cobrança sem order quando a order está paga (recusa antiga nunca encerra a atual);
     * devolve ASSOCIACAO_FEITA, ASSOCIACAO_IGNORADA ou ASSOCIACAO_ERRO (503 para o provedor reenviar).
     */
    private function associarOrder($externo) {
        $mercadoPago = new MercadoPago();
        $idPedido = $mercadoPago->getReferencia($externo);
        if ($idPedido === null && $mercadoPago->isErro()) {
            return self::ASSOCIACAO_ERRO;
        }
        if ($idPedido === null) {
            return self::ASSOCIACAO_IGNORADA;
        }
        $persistencia = new PersistenciaPagamento();
        $cobranca = $persistencia->getByPedido($idPedido);
        if ($cobranca === null && $persistencia->isErro()) {
            return self::ASSOCIACAO_ERRO;
        }
        if ($cobranca === null || $cobranca->getExterno() !== null || (!$cobranca->isAtiva() && !$cobranca->isEncerrada())) {
            return self::ASSOCIACAO_IGNORADA;
        }
        $teste = clone $cobranca;
        $teste->setExterno($externo);
        $consultada = $mercadoPago->consultar($teste);
        if ($consultada === null) {
            return self::ASSOCIACAO_ERRO;
        }
        if ($consultada->getSituacaoProvedor() !== ModelPagamento::SITUACAO_APROVADO) {
            return self::ASSOCIACAO_IGNORADA;
        }
        // 0 linhas = outra requisição gravou a order antes; quem chamou relê pelo id da order e decide.
        if ($persistencia->gravarExterno($cobranca->getId(), $externo) === null) {
            return self::ASSOCIACAO_ERRO;
        }
        return self::ASSOCIACAO_FEITA;
    }

    /** Relê a order da cobrança no provedor (fora de transação; rapida = timeout curto) e aplica o resultado; false se o provedor ou o banco falhou. */
    private function conciliar($cobranca, $rapida) {
        $mercadoPago = new MercadoPago();
        $consultada = $mercadoPago->consultar($cobranca, $rapida);
        if ($consultada === null) {
            return false;
        }
        return $this->aplicarConsulta($cobranca, $consultada);
    }

    /**
     * Aplica a situação lida no provedor: aprovado confirma o pedido, recusado/expirado encerra a cobrança ativa, aguardando completa o copia e cola, estorno total confirma o estorno (E26);
     * tudo por UPDATE condicional pela situação lida, então repetir não muda nada.
     */
    private function aplicarConsulta($cobranca, $consultada) {
        if ($consultada->getEstornoProvedor() === ModelPagamento::ESTORNO_ESTORNADO) {
            return $this->confirmarEstorno($cobranca);
        }
        if ($consultada->getEstornoProvedor() === ModelPagamento::ESTORNO_PARCIAL) {
            return $this->registrarEstornoParcial($cobranca);
        }
        $situacao = $consultada->getSituacaoProvedor();
        if ($situacao === ModelPagamento::SITUACAO_APROVADO) {
            return $this->aprovarCobranca($cobranca);
        }
        $persistencia = new PersistenciaPagamento();
        $novo = clone $cobranca;
        if (($situacao === ModelPagamento::SITUACAO_RECUSADO || $situacao === ModelPagamento::SITUACAO_EXPIRADO) && $cobranca->isAtiva()) {
            $novo->setSituacao($situacao);
            $novo->setMotivo($consultada->getMotivo());
            return $persistencia->transicionar($cobranca, $novo) !== null;
        }
        if ($situacao === null && $cobranca->isRegeravel() && $consultada->getCopiaCola() !== null) {
            $novo->setSituacao(ModelPagamento::SITUACAO_AGUARDANDO)->setExterno($consultada->getExterno())->setCopiaCola($consultada->getCopiaCola());
            return $persistencia->transicionar($cobranca, $novo) !== null;
        }
        return true;
    }

    /** Confere se o pedido tem devolução por item com estorno pedido pelo painel (solicitando ou estornado): então o estorno no provedor não é "fora do painel". */
    private function isEstornoDeDevolucao($idPedido) {
        $persistenciaDevolucao = new PersistenciaDevolucao();
        $devolucao = $persistenciaDevolucao->getByPedido($idPedido);
        if ($devolucao === null) {
            return false;
        }
        $estorno = (int) $devolucao->getEstorno();
        return $estorno === ModelDevolucao::ESTORNO_SOLICITANDO || $estorno === ModelDevolucao::ESTORNO_ESTORNADO;
    }

    /** Estorno parcial visto no provedor (fora do painel): a cobrança aprovada fica "parcial" e o Log avisa; o pedido não muda. false só se deu erro no banco. */
    private function registrarEstornoParcial($cobranca) {
        if (!$cobranca->isAprovado() || $cobranca->getEstornoSituacao() !== null) {
            return true;
        }
        $persistencia = new PersistenciaPagamento();
        $linhas = $persistencia->transicionarEstorno($cobranca, ModelPagamento::ESTORNO_PARCIAL);
        if ($linhas === 1 && !$this->isEstornoDeDevolucao($cobranca->getIdPedido())) {
            Log::erro("Mercado Pago: estorno parcial no pedido " . (int) $cobranca->getIdPedido() . "; confira o pedido.");
        }
        return $linhas !== null;
    }

    /** PIX aprovado no provedor: numa transação (repetida uma vez em deadlock) aplica a confirmação do painel com autor Sistema; false se deu erro (o webhook responde 5xx). */
    private function aprovarCobranca($cobranca) {
        for ($tentativa = 1; $tentativa <= self::TENTATIVAS; $tentativa++) {
            $ok = $this->gravarAprovacao($cobranca);
            if ($ok || !Conexao::isDeadlock()) {
                return $ok;
            }
        }
        return false;
    }

    /** Uma tentativa da aprovação: trava o pedido, aplica a confirmação e, se falhar, desfaz e restaura as notificações. */
    private function gravarAprovacao($cobranca) {
        $anteriores = $this->notificacoes;
        if (!Conexao::iniciarTransacao()) {
            return false;
        }
        try {
            $persistencia = new PersistenciaPedido();
            $pedido = $persistencia->bloquear($cobranca->getIdPedido());
            if ($pedido !== null && $persistencia->carregarItens([$pedido]) !== null
                && $this->aplicarAprovacao($pedido, $cobranca->getId()) && Conexao::confirmarTransacao()) {
                return true;
            }
        } catch (Throwable $ex) {
            Log::erro("Erro ao confirmar o PIX automático do pedido " . (int) $cobranca->getIdPedido(), $ex);
        }
        Conexao::desfazerTransacao();
        $this->notificacoes = $anteriores;
        return false;
    }

    /**
     * Com o pedido travado: cobrança a aprovado (UPDATE condicional) e pedido à espera passa pela confirmação do painel (pago com baixa, ou revisão sem estoque depois do prazo; e-mail PAGO depois do commit), autor Sistema.
     * Já pago/revisão/concluído: nada muda; cancelado antes: não reabre, fica com estorno pendente, linha do tempo e Log para o administrador estornar (E26).
     */
    private function aplicarAprovacao($pedido, $idCobranca) {
        $persistenciaPagamento = new PersistenciaPagamento();
        $atual = $persistenciaPagamento->getById($idCobranca);
        if ($atual === null) {
            return false;
        }
        $aprovouAgora = false;
        if (!$atual->isAprovado()) {
            $novo = clone $atual;
            $novo->setSituacao(ModelPagamento::SITUACAO_APROVADO);
            if ($persistenciaPagamento->transicionar($atual, $novo) !== 1) {
                return false;
            }
            $aprovouAgora = true;
        }
        if ($pedido->isAcaoPermitida(ModelPedido::ACAO_CONFIRMAR)) {
            return $this->confirmarPagamento($pedido, null) === self::ACAO_OK;
        }
        if ($aprovouAgora && (int) $pedido->getSituacao() === ModelPedido::SITUACAO_CANCELADO
            && (int) $pedido->getPagamentoSituacao() === ModelPedido::PAGAMENTO_PENDENTE) {
            Log::erro("Pagamento aprovado no Mercado Pago depois do cancelamento do pedido " . (int) $pedido->getId() . "; estorno pendente.");
            $novo = clone $pedido;
            $novo->setPagamentoSituacao(ModelPedido::PAGAMENTO_ESTORNO_PENDENTE);
            return $this->mudar($pedido, $novo, self::DESCRICAO_PAGO_CANCELADO, null, null) === self::ACAO_OK;
        }
        return true;
    }

    /** O pedido do cliente logado; de outro cliente, inexistente ou id inválido responde 404 (e devolve null); erro no banco, 500. */
    protected function lerPedidoDoCliente($id) {
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_PEDIDO_NAO_ENCONTRADO);
            return null;
        }
        $persistencia = new PersistenciaPedido();
        $pedido = $persistencia->getByUsuarioId($this->getIdUsuarioLogado(), $id);
        if ($pedido === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return null;
        }
        if ($pedido === null) {
            $this->responderNaoEncontrado(self::MENSAGEM_PEDIDO_NAO_ENCONTRADO);
            return null;
        }
        return $pedido;
    }

    /** Mensagem do aceite exigido conforme as páginas de termos e privacidade ativas; null se nenhuma (sem exigência); erro no banco exige as duas. */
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

    /** Grava no pedido as versões ativas de termos e privacidade, lidas dentro da transação (a desativada fica NULL); false se a página não existe, deu erro ou o aceite exigido não veio. */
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
     * Depois do commit e da resposta: envia os e-mails gravados na requisição e cancela no provedor as orders das cobranças encerradas.
     * Falha de envio fica na lista do painel para reenvio e a do cancelamento só vai para o Log; nenhuma afeta o pedido.
     */
    public function enviarNotificacoes() {
        if (empty($this->notificacoes) && empty($this->cancelamentos)) {
            return;
        }
        Ambiente::encerrarResposta();
        $controllerNotificacao = new ControllerNotificacao();
        foreach ($this->notificacoes as $notificacao) {
            $controllerNotificacao->enviar($notificacao);
        }
        $this->notificacoes = [];
        $mercadoPago = new MercadoPago();
        foreach ($this->cancelamentos as $cobranca) {
            $mercadoPago->cancelar($cobranca);
        }
        $this->cancelamentos = [];
    }

    /**
     * Expiração sem tarefa agendada: se há aguardando vencido, trava até LIMITE_EXPIRACAO deles e expira cada um (histórico do Sistema, e-mail e reservas apagadas).
     * Pagamento simultâneo não se perde (os dois travam o pedido); falha só vai para o Log e os e-mails saem em enviarNotificacoes().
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

    /** Quantos pedidos a última expiração marcou como expirados. */
    public function getTotalExpirados() {
        return $this->totalExpirados;
    }

    /** Numa transação, expira os pedidos vencidos já travados e encerra as cobranças deles; false se deu erro. */
    private function gravarExpiracao() {
        $anteriores = $this->notificacoes;
        $cancelamentos = $this->cancelamentos;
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
            $persistenciaPagamento = new PersistenciaPagamento();
            $persistenciaResgate = new PersistenciaResgate();
            if ($ok && $this->anotarCancelamentos($expirados) && $persistenciaReserva->removerPorPedidos($expirados)
                && $persistenciaResgate->liberarPorPedidos($expirados)
                && $persistenciaPagamento->encerrarPorPedidos($expirados, ModelPagamento::SITUACAO_EXPIRADO) && Conexao::confirmarTransacao()) {
                $this->totalExpirados += count($expirados);
                return true;
            }
        } catch (Throwable $ex) {
            Log::erro("Erro ao expirar pedidos vencidos", $ex);
        }
        Conexao::desfazerTransacao();
        $this->notificacoes = $anteriores;
        $this->cancelamentos = $cancelamentos;
        return false;
    }

    /** Guarda as cobranças ativas com order no provedor para cancelá-las depois do commit; false se deu erro. */
    private function anotarCancelamentos($idsPedido) {
        $persistencia = new PersistenciaPagamento();
        $ativas = $persistencia->getAtivasComExterno($idsPedido);
        if ($ativas === null) {
            return false;
        }
        foreach ($ativas as $cobranca) {
            $this->cancelamentos[] = $cobranca;
        }
        return true;
    }

    /** Painel, POST id: confirma o pagamento; com estoque baixa o físico (pago), depois do prazo sem estoque livre vai para revisão. */
    public function confirmar() {
        $this->executarAcao(ModelPedido::ACAO_CONFIRMAR, null);
    }

    /** Painel, POST id: tenta de novo a baixa do pedido em revisão; sem estoque livre responde 422 e nada muda. */
    public function liberar() {
        $this->executarAcao(ModelPedido::ACAO_LIBERAR, null);
    }

    /** Painel, POST id: envio aguardando → separando. */
    public function separar() {
        $this->executarAcao(ModelPedido::ACAO_SEPARAR, null);
    }

    /** Painel, POST id, rastreio (obrigatório fora da retirada): envio postado (na retirada, pronto para retirada) e e-mail. */
    public function postar() {
        $entrada = new ModelPedido();
        $rastreio = $this->getTexto("rastreio");
        if ($rastreio !== null) {
            $rastreio = strtoupper($rastreio);
        }
        $entrada->setRastreio($rastreio);
        $this->executarAcao(ModelPedido::ACAO_POSTAR, $entrada);
    }

    /** Painel, POST id: envio postado → entregue (retirado) e pedido concluído. */
    public function entregar() {
        $this->executarAcao(ModelPedido::ACAO_ENTREGAR, null);
    }

    /** Painel, POST id, numero e chave (44 dígitos, número igual ao da chave): grava a nota fiscal digitada; não muda a situação. */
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

    /** Painel, POST id: cancela aguardando, pago não postado (estoque volta, estorno pendente) ou revisão; postado ou entregue é recusado. */
    public function cancelar() {
        $this->executarAcao(ModelPedido::ACAO_CANCELAR, null);
    }

    /** Painel, POST id: postado ou entregue → envio em devolução e estorno pendente, sem devolver estoque (só na avaliação). */
    public function devolucao() {
        $this->executarAcao(ModelPedido::ACAO_DEVOLUCAO, null);
    }

    /** Painel, POST id: estorno pendente → estornado; PIX manual só registra, no Mercado Pago pede o reembolso total depois do commit (E26). */
    public function estornar() {
        $this->executarAcao(ModelPedido::ACAO_ESTORNAR, null);
    }

    /** Painel, POST id: o produto devolvido chegou à loja; registra a devolução junto se ainda não estava, sem mexer no estoque. */
    public function receberDevolucao() {
        $this->executarAcao(ModelPedido::ACAO_RECEBER_DEVOLUCAO, null);
    }

    /** Painel, POST id e quantidade_<id do item>: avalia os itens recebidos; o que volta vira entrada de estoque, o resto é avaria (avaliar de novo é 422). */
    public function avaliarDevolucao() {
        $this->executarAcao(ModelPedido::ACAO_AVALIAR_DEVOLUCAO, null);
    }

    /** Painel, POST id: estorna só os itens aceitos da devolução por item (E45); parcial no Mercado Pago, só registro no PIX manual. */
    public function estornarDevolucaoItens() {
        $this->executarAcao(ModelPedido::ACAO_ESTORNAR_DEVOLUCAO, null);
    }

    /** Painel, POST id: troca avaliada → cria o pedido de troca vinculado, sem cobrança, e baixa a peça nova do estoque (E45). */
    public function trocarDevolucao() {
        $this->executarAcao(ModelPedido::ACAO_TROCAR_DEVOLUCAO, null);
    }

    /** Painel, POST id, observacao (obrigatória): recusa a devolução solicitada ou recebida e avisa o cliente. */
    public function recusarDevolucao() {
        $this->executarAcao(ModelPedido::ACAO_RECUSAR_DEVOLUCAO, null);
    }

    /**
     * Cliente, POST id e motivo?: direito de arrependimento (CDC art. 49) do próprio pedido pago ou concluído, até 7 dias da entrega; cria a devolução com protocolo,
     * histórico e e-mail de recibo (201); repetir devolve a mesma (200).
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

    /** Numa transação: trava o pedido, confere o dono e o prazo e grava a devolução, o histórico e o e-mail. */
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

    /** Com o pedido travado: já existe devolução (ACAO_OK), fora do prazo ou da situação (422) ou cria a devolução com protocolo novo, histórico e e-mail. */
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

    // ---- Devolução e troca por item (E45) ----

    const TIPOS_TEXTO = ["devolucao" => ModelDevolucao::TIPO_DEVOLUCAO, "troca" => ModelDevolucao::TIPO_TROCA];
    const CATEGORIAS_TEXTO = [
        "arrependimento" => ModelDevolucao::CATEGORIA_ARREPENDIMENTO,
        "defeito" => ModelDevolucao::CATEGORIA_DEFEITO,
        "tamanho" => ModelDevolucao::CATEGORIA_TAMANHO,
        "outro" => ModelDevolucao::CATEGORIA_OUTRO
    ];
    const MENSAGEM_ERRO_SOLICITACAO = "Não foi possível registrar a solicitação. Tente novamente.";
    const MENSAGEM_ESTORNO_DEVOLUCAO_SEM_VALOR = "Não há valor a estornar para esta devolução.";
    const MENSAGEM_ESTORNO_PARCIAL_COBRANCA = "O valor a estornar passa do valor pago.";

    // Arquivos das fotos gravados na transação da solicitação: apagados se a transação for desfeita.
    private $fotosGravadas = [];

    // Alguma foto já foi movida do temporário: o arquivo enviado não existe mais, então a transação não pode ser repetida.
    private $fotosMovidas = false;

    // Devoluções marcadas como "estorno solicitando" na transação da ação: o Mercado Pago é chamado depois do commit.
    private $estornosDevolucao = [];

    /**
     * Cliente, POST multipart: pede devolução ou troca por item (E45) com tipo, categoria, descricao, quantidade_/variacao_<id do item> e fotos[] (até 3), só do dono (outro = 404).
     * Prazo da entrega: 7 dias (arrependimento, tamanho, outro) ou 90 (defeito); a peça da troca não é reservada; repetir devolve a mesma (200).
     */
    public function solicitar() {
        $id = $this->getInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_PEDIDO_NAO_ENCONTRADO);
            return;
        }
        $validate = new Validate();
        $tipo = $this->lerCodigoTexto("tipo", self::TIPOS_TEXTO, $validate);
        $categoria = $this->lerCodigoTexto("categoria", self::CATEGORIAS_TEXTO, $validate);
        $motivo = $this->getTexto("descricao");
        $validate->max("descricao", $motivo, ModelDevolucao::TAMANHO_MOTIVO);
        if ($categoria === ModelDevolucao::CATEGORIA_DEFEITO) {
            $validate->required("descricao", $motivo);
        }
        if ($tipo === ModelDevolucao::TIPO_TROCA && $categoria === ModelDevolucao::CATEGORIA_ARREPENDIMENTO) {
            $validate->addError("tipo", "A troca não vale para o arrependimento. Escolha a devolução ou outro motivo.");
        }
        $fotos = $this->getRequest()->getArquivos("fotos");
        if (count($fotos) > ModelDevolucao::MAXIMO_FOTOS) {
            $validate->addError("fotos", "Envie até " . ModelDevolucao::MAXIMO_FOTOS . " fotos.");
        }
        foreach ($fotos as $foto) {
            Upload::validarImagem($foto, $validate, "fotos");
        }
        if ($categoria === ModelDevolucao::CATEGORIA_DEFEITO && empty($fotos)) {
            $validate->addError("fotos", "Envie ao menos uma foto do defeito.");
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $resultado = self::ACAO_ERRO;
        for ($tentativa = 1; $tentativa <= self::TENTATIVAS; $tentativa++) {
            $validate = new Validate();
            $resultado = $this->gravarSolicitacao($id, $tipo, $categoria, $motivo, $fotos, $validate);
            if ($resultado !== self::ACAO_ERRO || $this->fotosMovidas || !Conexao::isDeadlock()) {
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
        $this->responderErro(self::MENSAGEM_ERRO_SOLICITACAO, HttpStatus::INTERNAL_SERVER_ERROR);
    }

    /** Lê um campo de texto que é uma chave do mapa (tipo, categoria) e devolve o código; fora do mapa vira erro no Validate. */
    private function lerCodigoTexto($nome, $mapa, $validate) {
        $texto = $this->getTexto($nome);
        if ($texto !== null && isset($mapa[strtolower($texto)])) {
            return $mapa[strtolower($texto)];
        }
        $validate->addError($nome, "Escolha uma opção válida.");
        return null;
    }

    /** Numa transação: trava o pedido, confere o dono e grava a solicitação com as fotos (arquivos apagados se a transação for desfeita). */
    private function gravarSolicitacao($id, $tipo, $categoria, $motivo, $fotos, $validate) {
        $this->notificacoes = [];
        $this->devolucaoCriada = false;
        $this->fotosGravadas = [];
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
                $resultado = $this->criarSolicitacao($pedido, $tipo, $categoria, $motivo, $fotos, $validate);
            }
            if ($resultado === self::ACAO_OK) {
                if (Conexao::confirmarTransacao()) {
                    $this->fotosGravadas = [];
                    return self::ACAO_OK;
                }
                $resultado = self::ACAO_ERRO;
            }
        } catch (Throwable $ex) {
            Log::erro("Erro na solicitação do pedido " . (int) $id, $ex);
            $resultado = self::ACAO_ERRO;
        }
        Conexao::desfazerTransacao();
        foreach ($this->fotosGravadas as $nome) {
            Upload::remover(Upload::getDiretorioPrivado(ModelFoto::SUBPASTA), $nome);
        }
        $this->fotosGravadas = [];
        $this->notificacoes = [];
        $this->devolucaoCriada = false;
        return $resultado;
    }

    /** Com o pedido travado: já existe devolução (ACAO_OK), prazo ou itens inválidos (422) ou cria devolução, itens, fotos, histórico e e-mail de recibo. */
    private function criarSolicitacao($pedido, $tipo, $categoria, $motivo, $fotos, $validate) {
        $persistencia = new PersistenciaDevolucao();
        $existente = $persistencia->getByPedido($pedido->getId());
        if ($existente === null && $persistencia->isErro()) {
            return self::ACAO_ERRO;
        }
        if ($existente !== null) {
            return self::ACAO_OK;
        }
        if (!$pedido->isSolicitacaoPermitida($categoria)) {
            $validate->addError("solicitacao", $pedido->getMensagemSolicitacaoNegada($categoria));
            return self::ACAO_RECUSADA;
        }
        $persistenciaPedido = new PersistenciaPedido();
        if ($persistenciaPedido->carregarItens([$pedido]) === null) {
            return self::ACAO_ERRO;
        }
        $escolhidos = $this->lerItensSolicitados($pedido, $tipo, $validate);
        if (!$validate->check()) {
            return self::ACAO_RECUSADA;
        }
        if ($tipo === ModelDevolucao::TIPO_TROCA) {
            $resultado = $this->conferirTroca($escolhidos, $validate);
            if ($resultado !== self::ACAO_OK) {
                return $resultado;
            }
        }

        $devolucao = new ModelDevolucao();
        $devolucao->setIdPedido((int) $pedido->getId())->setIdUsuario((int) $this->getIdUsuarioLogado())->setMotivo($motivo);
        $devolucao->setTipo($tipo)->setCategoria($categoria);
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
        $devolucao = $persistencia->getByPedido($pedido->getId());
        if ($devolucao === null) {
            return self::ACAO_ERRO;
        }
        if (!$this->gravarItensEFotos($devolucao, $escolhidos, $fotos)) {
            return self::ACAO_ERRO;
        }
        $persistenciaSolicitacao = new PersistenciaSolicitacao();
        $solicitacoes = $persistenciaSolicitacao->getByDevolucao($devolucao->getId());
        if ($solicitacoes === null) {
            return self::ACAO_ERRO;
        }
        $devolucao->setSolicitacoes($solicitacoes);

        $persistenciaHistorico = new PersistenciaHistorico();
        $descricao = $devolucao->getTipoDescricao() . " solicitada (protocolo " . $devolucao->getProtocolo() . ")";
        if ($categoria === ModelDevolucao::CATEGORIA_ARREPENDIMENTO) {
            $descricao = "Arrependimento solicitado (protocolo " . $devolucao->getProtocolo() . ")";
        }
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

    /** Lê quantidade_<id> (e variacao_<id> na troca) conferidos contra os itens do pedido e devolve ModelSolicitacao[]; erro por campo no Validate. */
    private function lerItensSolicitados($pedido, $tipo, $validate) {
        $escolhidos = [];
        foreach ($pedido->getItens() as $item) {
            $idItem = (int) $item->getId();
            $quantidade = $this->getInteiro("quantidade_" . $idItem);
            if ($quantidade === null || $quantidade === 0) {
                continue;
            }
            $comprada = (int) $item->getQuantidade();
            if ($quantidade < 0 || $quantidade > $comprada) {
                $validate->addError("quantidade_" . $idItem, "Informe de 0 a " . $comprada . " unidades de " . $item->getProduto() . ".");
                continue;
            }
            $solicitacao = new ModelSolicitacao();
            $solicitacao->setIdItem($idItem)->setQuantidade($quantidade)->setProduto($item->getProduto());
            $solicitacao->setIdProduto($item->getIdProduto())->setIdVariacaoItem($item->getIdVariacao());
            if ($tipo === ModelDevolucao::TIPO_TROCA) {
                $idVariacao = $this->getInteiro("variacao_" . $idItem);
                if ($idVariacao === null || $idVariacao < 1) {
                    $validate->addError("variacao_" . $idItem, "Escolha a cor e o tamanho desejados para " . $item->getProduto() . ".");
                    continue;
                }
                $solicitacao->setIdVariacao($idVariacao);
            }
            $escolhidos[] = $solicitacao;
        }
        if (empty($escolhidos) && $validate->check()) {
            $validate->addError("itens", "Escolha ao menos um item e a quantidade.");
        }
        return $escolhidos;
    }

    /** Troca: cada variação desejada existe, é do mesmo produto, difere da comprada e tem disponível para a soma pedida; nada é reservado. */
    private function conferirTroca($escolhidos, $validate) {
        $persistenciaVariacao = new PersistenciaVariacao();
        $pedidas = [];
        foreach ($escolhidos as $solicitacao) {
            $idVariacao = (int) $solicitacao->getIdVariacao();
            $campo = "variacao_" . (int) $solicitacao->getIdItem();
            $variacao = $persistenciaVariacao->getById($idVariacao);
            if ($variacao === null && $persistenciaVariacao->isErro()) {
                return self::ACAO_ERRO;
            }
            if ($variacao === null || $solicitacao->getIdProduto() === null
                || (int) $variacao->getIdProduto() !== (int) $solicitacao->getIdProduto()) {
                $validate->addError($campo, "Escolha uma cor e um tamanho do mesmo produto (" . $solicitacao->getProduto() . ").");
                continue;
            }
            if ($solicitacao->getIdVariacaoItem() !== null && $idVariacao === (int) $solicitacao->getIdVariacaoItem()) {
                $validate->addError($campo, "Escolha uma cor ou tamanho diferente do que você recebeu (" . $solicitacao->getProduto() . ").");
                continue;
            }
            if (!isset($pedidas[$idVariacao])) {
                $pedidas[$idVariacao] = 0;
            }
            $pedidas[$idVariacao] += (int) $solicitacao->getQuantidade();
        }
        if (!$validate->check()) {
            return self::ACAO_RECUSADA;
        }
        $reservado = new PersistenciaReserva();
        $mapaReservado = $reservado->getReservadoPorVariacao(array_keys($pedidas));
        if ($mapaReservado === null) {
            return self::ACAO_ERRO;
        }
        foreach ($pedidas as $idVariacao => $quantidade) {
            $variacao = $persistenciaVariacao->getById($idVariacao);
            if ($variacao === null) {
                return self::ACAO_ERRO;
            }
            $livre = (int) $variacao->getQuantidade();
            if (isset($mapaReservado[$idVariacao])) {
                $livre -= (int) $mapaReservado[$idVariacao];
            }
            if ($livre < $quantidade) {
                foreach ($escolhidos as $solicitacao) {
                    if ((int) $solicitacao->getIdVariacao() === $idVariacao) {
                        $validate->addError("variacao_" . (int) $solicitacao->getIdItem(), "A opção escolhida para " . $solicitacao->getProduto() . " não tem " . $quantidade . " unidade(s) disponível(is) agora.");
                    }
                }
            }
        }
        if (!$validate->check()) {
            return self::ACAO_RECUSADA;
        }
        return self::ACAO_OK;
    }

    /** Grava os itens pedidos e move as fotos para a pasta privada (nome aleatório), registrando cada uma; false se algo falhou. */
    private function gravarItensEFotos($devolucao, $escolhidos, $fotos) {
        $persistenciaSolicitacao = new PersistenciaSolicitacao();
        foreach ($escolhidos as $solicitacao) {
            $solicitacao->setIdDevolucao((int) $devolucao->getId());
            if ($persistenciaSolicitacao->insere($solicitacao) === null) {
                return false;
            }
        }
        $persistenciaFoto = new PersistenciaFoto();
        foreach ($fotos as $arquivo) {
            $nome = Upload::salvarImagem($arquivo, Upload::getDiretorioPrivado(ModelFoto::SUBPASTA));
            if ($nome === null) {
                return false;
            }
            $this->fotosGravadas[] = $nome;
            $this->fotosMovidas = true;
            $foto = new ModelFoto();
            $foto->setIdDevolucao((int) $devolucao->getId())->setArquivo($nome);
            if ($persistenciaFoto->insere($foto) === null) {
                return false;
            }
        }
        return true;
    }

    /** Avaliação por item (E45): aceita_/quantidade_<id do item>; trava as variações, grava entradas, a avaliação e, na devolução, o valor a estornar; e-mail ao cliente. */
    private function registrarAvaliacaoPorItem($pedido, $idUsuario, $validate) {
        $devolucao = $pedido->getDevolucao();
        $itens = [];
        foreach ($pedido->getItens() as $item) {
            $itens[(int) $item->getId()] = $item;
        }
        $quantidades = [];
        $voltaram = 0;
        $avariados = 0;
        $recusados = 0;
        $valorItens = 0;
        foreach ($devolucao->getSolicitacoes() as $solicitacao) {
            $idItem = (int) $solicitacao->getIdItem();
            $pedida = (int) $solicitacao->getQuantidade();
            $campoAceita = "aceita_" . $idItem;
            $campoVolta = "quantidade_" . $idItem;
            $aceita = $this->getInteiro($campoAceita);
            if ($aceita === null) {
                $aceita = $pedida;
            }
            $volta = $this->getInteiro($campoVolta);
            if ($aceita < 0 || $aceita > $pedida) {
                $validate->addError($campoAceita, "Informe de 0 a " . $pedida . " unidades aceitas de " . $solicitacao->getProduto() . ".");
                continue;
            }
            if ($volta === null || $volta < 0 || $volta > $aceita) {
                $validate->addError($campoVolta, "Informe de 0 a " . $aceita . " unidades que voltam ao estoque de " . $solicitacao->getProduto() . ".");
                continue;
            }
            $item = null;
            if (isset($itens[$idItem])) {
                $item = $itens[$idItem];
            }
            if ($item === null) {
                return self::ACAO_ERRO;
            }
            if ($volta > 0 && $item->getIdVariacao() === null) {
                $validate->addError($campoVolta, $solicitacao->getProduto() . " foi excluído do cadastro: só pode ser registrado como avaria.");
                continue;
            }
            $solicitacao->setAceita($aceita)->setVoltou($volta);
            $voltaram += $volta;
            $avariados += $aceita - $volta;
            $recusados += $pedida - $aceita;
            $valorItens += $aceita * Dinheiro::paraCentavos($item->getPreco());
            if ($volta > 0) {
                $idVariacao = (int) $item->getIdVariacao();
                if (!isset($quantidades[$idVariacao])) {
                    $quantidades[$idVariacao] = 0;
                }
                $quantidades[$idVariacao] += $volta;
            }
        }
        $nota = $this->getTexto("observacao");
        $validate->max("observacao", $nota, ModelDevolucao::TAMANHO_NOTA_AVALIACAO);
        if (!$validate->check()) {
            return self::ACAO_RECUSADA;
        }

        $resultado = $this->devolverAoEstoque($pedido, $devolucao, $quantidades, $idUsuario, $validate);
        if ($resultado !== self::ACAO_OK) {
            return $resultado;
        }
        $persistenciaSolicitacao = new PersistenciaSolicitacao();
        foreach ($devolucao->getSolicitacoes() as $solicitacao) {
            $linhas = $persistenciaSolicitacao->avaliar($solicitacao->getId(), $solicitacao->getAceita(), $solicitacao->getVoltou());
            if ($linhas === null) {
                return self::ACAO_ERRO;
            }
            if ($linhas !== 1) {
                return self::ACAO_MUDOU;
            }
        }
        $resumo = ModelDevolucao::descreverAvaliacao($voltaram, $avariados);
        if ($recusados > 0) {
            $resumo .= ", " . $recusados . " não aceito(s)";
        }
        $observacao = $resumo . ".";
        if (!$devolucao->isTroca()) {
            $centavos = $this->calcularEstornoDevolucao($pedido, $devolucao, $valorItens);
            $devolucao->setValorEstornar(Dinheiro::paraTexto($centavos));
            $observacao .= " Valor a devolver: R$ " . number_format($centavos / 100, 2, ",", ".") . ".";
        }
        if ($nota !== null) {
            $observacao .= " " . $nota;
        }
        $antes = $devolucao->getRecorteAuditoria();
        $resultado = $this->mudarDevolucao($pedido, ModelDevolucao::SITUACAO_CONCLUIDA, mb_substr($observacao, 0, ModelDevolucao::TAMANHO_OBSERVACAO),
            "Devolução avaliada (protocolo " . $devolucao->getProtocolo() . "): " . $resumo, $idUsuario, ModelNotificacao::EVENTO_ARREPENDIMENTO);
        return $this->auditarDevolucao($resultado, $pedido, $antes);
    }

    /** Valor (centavos) dos itens aceitos menos a parte proporcional dos descontos (promoção, cupom, meio); o frete só volta no arrependimento total (CDC art. 49), sem passar do total pago. */
    private function calcularEstornoDevolucao($pedido, $devolucao, $valorItens) {
        $subtotal = Dinheiro::paraCentavos($pedido->getSubtotalBruto()) - Dinheiro::paraCentavos($pedido->getDesconto());
        $descontoPagamento = Dinheiro::paraCentavos($pedido->getDescontoPagamento()) + Dinheiro::paraCentavos($pedido->getCupomDesconto())
            + Dinheiro::paraCentavos($pedido->getPromocaoDesconto());
        $valor = $valorItens;
        if ($descontoPagamento > 0 && $subtotal > 0) {
            $valor = intdiv($valorItens * ($subtotal - $descontoPagamento), $subtotal);
        }
        $comprado = 0;
        foreach ($pedido->getItens() as $item) {
            $comprado += (int) $item->getQuantidade();
        }
        if ((int) $devolucao->getCategoria() === ModelDevolucao::CATEGORIA_ARREPENDIMENTO && $devolucao->getAceitasTotal() === $comprado) {
            $valor += Dinheiro::paraCentavos($pedido->getFrete());
        }
        $total = Dinheiro::paraCentavos($pedido->getTotal());
        if ($valor > $total) {
            $valor = $total;
        }
        return $valor;
    }

    /** Estorno dos itens aceitos (E45): PIX manual vai a estornado; Mercado Pago vai a "solicitando" e o reembolso parcial sai depois do commit, com idempotência por devolução. */
    private function estornarDevolucao($pedido, $idUsuario, $validate) {
        $devolucao = $pedido->getDevolucao();
        $valor = $devolucao->getValorEstornarCentavos() - $devolucao->getValorEstornadoCentavos();
        if ($valor < 1 || $valor > Dinheiro::paraCentavos($pedido->getTotal())) {
            $validate->addError("acao", self::MENSAGEM_ESTORNO_DEVOLUCAO_SEM_VALOR);
            return self::ACAO_RECUSADA;
        }
        $cobranca = $pedido->getCobranca();
        $automatico = $pedido->isMercadoPago() && $cobranca !== null && $cobranca->isEstornavel();
        if ($automatico && $valor > $cobranca->getValorCentavos()) {
            $validate->addError("acao", self::MENSAGEM_ESTORNO_PARCIAL_COBRANCA);
            return self::ACAO_RECUSADA;
        }
        if ($automatico && !MercadoPago::isConfigurado()) {
            $validate->addError("acao", self::MENSAGEM_ESTORNO_INDISPONIVEL);
            return self::ACAO_RECUSADA;
        }
        $antes = $devolucao->getRecorteAuditoria();
        $novo = clone $devolucao;
        $texto = "R$ " . number_format($valor / 100, 2, ",", ".");
        $descricao = "Estorno de " . $texto . " dos itens da devolução (protocolo " . $devolucao->getProtocolo() . ") feito";
        $evento = ModelNotificacao::EVENTO_ESTORNADO;
        $novo->setEstorno(ModelDevolucao::ESTORNO_ESTORNADO)->setValorEstornado(Dinheiro::paraTexto($devolucao->getValorEstornarCentavos()));
        if ($automatico) {
            $novo->setEstorno(ModelDevolucao::ESTORNO_SOLICITANDO)->setValorEstornado($devolucao->getValorEstornado());
            $descricao = "Estorno de " . $texto . " dos itens da devolução (protocolo " . $devolucao->getProtocolo() . ") solicitado ao Mercado Pago";
            $evento = null;
        }
        $persistencia = new PersistenciaDevolucao();
        $linhas = $persistencia->transicionarEstorno($devolucao, $novo);
        if ($linhas === null) {
            return self::ACAO_ERRO;
        }
        if ($linhas !== 1) {
            return self::ACAO_MUDOU;
        }
        $pedido->setDevolucao($novo);
        $persistenciaHistorico = new PersistenciaHistorico();
        if (!$persistenciaHistorico->registrar($pedido->getId(), $pedido->getSituacao(), $descricao, $idUsuario)) {
            return self::ACAO_ERRO;
        }
        if ($evento !== null) {
            $controllerNotificacao = new ControllerNotificacao();
            $notificacao = $controllerNotificacao->registrar($pedido, $evento, null, $novo);
            if ($notificacao === null) {
                return self::ACAO_ERRO;
            }
            $this->notificacoes[] = $notificacao;
        }
        if ($automatico) {
            $this->estornosDevolucao[] = (int) $devolucao->getId();
        }
        if (!$this->auditarAlteracao(ModelAuditoria::DEVOLUCAO_ESTORNAR, ModelAuditoria::ENTIDADE_DEVOLUCAO, (int) $devolucao->getId(), $antes, $novo->getRecorteAuditoria())) {
            return self::ACAO_ERRO;
        }
        return self::ACAO_OK;
    }

    /** Depois do commit e antes da resposta: pede ao Mercado Pago o reembolso parcial de cada devolução marcada; aceito = estornado, falhou = "falha". */
    private function solicitarEstornosDevolucao() {
        $ids = $this->estornosDevolucao;
        $this->estornosDevolucao = [];
        $persistencia = new PersistenciaDevolucao();
        $persistenciaPedido = new PersistenciaPedido();
        $persistenciaPagamento = new PersistenciaPagamento();
        $mercadoPago = new MercadoPago();
        foreach ($ids as $id) {
            $devolucao = $persistencia->getById($id);
            if ($devolucao === null || (int) $devolucao->getEstorno() !== ModelDevolucao::ESTORNO_SOLICITANDO) {
                continue;
            }
            $cobranca = $persistenciaPagamento->getByPedido($devolucao->getIdPedido());
            if ($cobranca === null) {
                Log::erro("Estorno da devolução " . (int) $id . " sem cobrança no Mercado Pago.");
                continue;
            }
            $centavos = $devolucao->getValorEstornarCentavos() - $devolucao->getValorEstornadoCentavos();
            $resultado = $mercadoPago->estornar($cobranca, $centavos, "devolucao-" . (int) $id);
            $this->concluirEstornoDevolucao($devolucao, $resultado !== null, $centavos);
        }
    }

    /** Grava o resultado do estorno da devolução (pedido travado): de "solicitando" a estornado (histórico e e-mail) ou falha; erro só vai para o Log. */
    private function concluirEstornoDevolucao($devolucao, $aceito, $centavos) {
        if (!Conexao::iniciarTransacao()) {
            return;
        }
        try {
            $persistenciaPedido = new PersistenciaPedido();
            $pedido = $persistenciaPedido->bloquear($devolucao->getIdPedido());
            $persistencia = new PersistenciaDevolucao();
            $novo = clone $devolucao;
            $descricao = "Não foi possível pedir o estorno dos itens da devolução ao Mercado Pago; tente novamente";
            $novo->setEstorno(ModelDevolucao::ESTORNO_FALHA);
            if ($aceito) {
                $novo->setEstorno(ModelDevolucao::ESTORNO_ESTORNADO)->setValorEstornado(Dinheiro::paraTexto($devolucao->getValorEstornarCentavos()));
                $descricao = "Estorno de R$ " . number_format($centavos / 100, 2, ",", ".") . " dos itens da devolução (protocolo "
                    . $devolucao->getProtocolo() . ") aceito pelo Mercado Pago";
            }
            $persistenciaHistorico = new PersistenciaHistorico();
            $pronto = $pedido !== null && $persistencia->transicionarEstorno($devolucao, $novo) === 1
                && $persistenciaHistorico->registrar($pedido->getId(), $pedido->getSituacao(), $descricao, null);
            $notificacao = null;
            if ($pronto && $aceito) {
                $controllerNotificacao = new ControllerNotificacao();
                $notificacao = $controllerNotificacao->registrar($pedido, ModelNotificacao::EVENTO_ESTORNADO, null, $novo);
                $pronto = $notificacao !== null;
            }
            if ($pronto && Conexao::confirmarTransacao()) {
                if ($notificacao !== null) {
                    $this->notificacoes[] = $notificacao;
                }
                return;
            }
        } catch (Throwable $ex) {
            Log::erro("Erro ao gravar o estorno da devolução " . (int) $devolucao->getId(), $ex);
        }
        Conexao::desfazerTransacao();
    }

    /** Troca avaliada: cria o pedido de troca (D26) ligado ao original, sem cobrança, com a peça desejada baixada do estoque (sem disponível = 422) e a devolução vira "troca criada". */
    private function criarTroca($pedido, $idUsuario, $validate) {
        $devolucao = $pedido->getDevolucao();
        $persistenciaPedido = new PersistenciaPedido();
        $existente = $persistenciaPedido->getByOriginal($pedido->getId());
        if ($existente !== null || $persistenciaPedido->isErro()) {
            if ($existente !== null) {
                $validate->addError("acao", "A troca deste pedido já foi criada (pedido nº " . (int) $existente->getId() . ").");
                return self::ACAO_RECUSADA;
            }
            return self::ACAO_ERRO;
        }
        $itens = [];
        foreach ($pedido->getItens() as $item) {
            $itens[(int) $item->getId()] = $item;
        }
        $quantidades = [];
        foreach ($devolucao->getSolicitacoes() as $solicitacao) {
            if ((int) $solicitacao->getAceita() < 1) {
                continue;
            }
            if ($solicitacao->getIdVariacao() === null || !isset($itens[(int) $solicitacao->getIdItem()])) {
                $validate->addError("acao", "A opção desejada de " . $solicitacao->getProduto() . " foi excluída do cadastro. Recuse ou combine outra opção com o cliente.");
                return self::ACAO_RECUSADA;
            }
            $idVariacao = (int) $solicitacao->getIdVariacao();
            if (!isset($quantidades[$idVariacao])) {
                $quantidades[$idVariacao] = 0;
            }
            $quantidades[$idVariacao] += (int) $solicitacao->getAceita();
        }
        if (empty($quantidades)) {
            $validate->addError("acao", "Nenhuma unidade foi aceita para a troca.");
            return self::ACAO_RECUSADA;
        }
        $persistenciaVariacao = new PersistenciaVariacao();
        $lista = $persistenciaVariacao->bloquear(array_keys($quantidades));
        if ($lista === null) {
            return self::ACAO_ERRO;
        }
        $variacoes = [];
        foreach ($lista as $variacao) {
            $variacoes[(int) $variacao->getId()] = $variacao;
        }
        $persistenciaReserva = new PersistenciaReserva();
        $reservado = $persistenciaReserva->getReservadoPorVariacao(array_keys($quantidades), null, true);
        if ($reservado === null) {
            return self::ACAO_ERRO;
        }
        foreach ($quantidades as $idVariacao => $quantidade) {
            if (!isset($variacoes[$idVariacao])) {
                $validate->addError("acao", "Uma opção desejada foi excluída do estoque.");
                return self::ACAO_RECUSADA;
            }
            $livre = (int) $variacoes[$idVariacao]->getQuantidade();
            if (isset($reservado[$idVariacao])) {
                $livre -= (int) $reservado[$idVariacao];
            }
            if ($livre < $quantidade) {
                $validate->addError("acao", "Sem estoque disponível para a troca: faltam peças da opção desejada (há " . max($livre, 0) . ", precisa de " . $quantidade . ").");
                return self::ACAO_RECUSADA;
            }
        }

        $agora = DateUtils::currentDateTime();
        $troca = clone $pedido;
        $troca->setId(null)->setIdOriginal((int) $pedido->getId())->setSituacao(ModelPedido::SITUACAO_PAGO);
        $troca->setPagamentoSituacao(ModelPedido::PAGAMENTO_APROVADO)->setEnvioSituacao(ModelPedido::ENVIO_AGUARDANDO);
        $troca->setChave(ModelPagamento::gerarIdempotencia())->setExpiraEm($agora)->setPagoEm($agora);
        $troca->setRastreio(null)->setNotaNumero(null)->setNotaChave(null)->setPostadoEm(null)->setEntregueEm(null)->setCanceladoEm(null);
        $troca->setTermosVersao(null)->setPrivacidadeVersao(null)->setDescontoPagamento("0.00")->setFrete("0.00")->setTotal("0.00");
        $troca->setCupom(null)->setCupomDesconto("0.00")->setCupomFrete(0);
        $troca->setPromocaoDesconto("0.00")->setPromocaoNome(null)->setPromocaoFrete(0);
        $troca->setItens([])->setDevolucao(null)->setCobranca(null);
        $bruto = 0;
        $novosItens = [];
        foreach ($devolucao->getSolicitacoes() as $solicitacao) {
            $aceita = (int) $solicitacao->getAceita();
            if ($aceita < 1) {
                continue;
            }
            $original = $itens[(int) $solicitacao->getIdItem()];
            $variacao = $variacoes[(int) $solicitacao->getIdVariacao()];
            $persistenciaCor = new PersistenciaCor();
            $persistenciaTamanho = new PersistenciaTamanho();
            $cor = $persistenciaCor->getById($variacao->getIdCor());
            $tamanho = $persistenciaTamanho->getById($variacao->getIdTamanho());
            if ($cor === null || $tamanho === null) {
                return self::ACAO_ERRO;
            }
            $novo = new ModelItem();
            $novo->setIdVariacao((int) $variacao->getId())->setIdProduto($original->getIdProduto())->setProduto($original->getProduto());
            $novo->setSku($original->getSku())->setCor($cor->getNome())->setHex($cor->getHex())->setTamanho($tamanho->getNome());
            $novo->setCapa($original->getCapa())->setPreco("0.00")->setPrecoNormal($original->getPrecoNormal());
            $novo->setCusto($original->getCusto())->setQuantidade($aceita)->setSubtotal("0.00");
            $bruto += $aceita * Dinheiro::paraCentavos($original->getPrecoNormal());
            $novosItens[] = $novo;
        }
        $troca->setSubtotalBruto(Dinheiro::paraTexto($bruto))->setDesconto(Dinheiro::paraTexto($bruto));
        if ($persistenciaPedido->insere($troca) === null) {
            return self::ACAO_ERRO;
        }
        $persistenciaItem = new PersistenciaItem();
        foreach ($novosItens as $novo) {
            $novo->setIdPedido((int) $troca->getId());
            if ($persistenciaItem->insere($novo) === null) {
                return self::ACAO_ERRO;
            }
        }
        $troca->setItens($novosItens);
        if (!$this->movimentar($troca, $variacoes, ModelEstoque::TIPO_SAIDA, $idUsuario, "Troca do pedido nº " . (int) $pedido->getId() . " (protocolo " . $devolucao->getProtocolo() . ")")) {
            return self::ACAO_ERRO;
        }
        $persistenciaHistorico = new PersistenciaHistorico();
        if (!$persistenciaHistorico->registrar($troca->getId(), ModelPedido::SITUACAO_PAGO, "Pedido de troca criado a partir do pedido nº " . (int) $pedido->getId(), $idUsuario)) {
            return self::ACAO_ERRO;
        }
        $antes = $devolucao->getRecorteAuditoria();
        $devolucao->setIdTroca((int) $troca->getId());
        $frete = "Frete da troca por conta do cliente (a loja combina a cobrança).";
        if ((int) $devolucao->getCategoria() === ModelDevolucao::CATEGORIA_DEFEITO) {
            $frete = "Frete da troca por conta da loja (defeito).";
        }
        $resultado = $this->mudarDevolucao($pedido, ModelDevolucao::SITUACAO_TROCADA, $devolucao->getObservacao(),
            "Troca aprovada (protocolo " . $devolucao->getProtocolo() . "): pedido de troca nº " . (int) $troca->getId() . ". " . $frete,
            $idUsuario, ModelNotificacao::EVENTO_ARREPENDIMENTO);
        if ($resultado !== self::ACAO_OK) {
            return $resultado;
        }
        if (!$this->auditarAlteracao(ModelAuditoria::DEVOLUCAO_TROCAR, ModelAuditoria::ENTIDADE_DEVOLUCAO, (int) $devolucao->getId(), $antes, $pedido->getDevolucao()->getRecorteAuditoria())) {
            return self::ACAO_ERRO;
        }
        return self::ACAO_OK;
    }

    /** Entradas no estoque da avaliação: trava as variações (id crescente, depois do pedido) e grava uma entrada por variação (id da variação => unidades que voltam). */
    private function devolverAoEstoque($pedido, $devolucao, $quantidades, $idUsuario, $validate) {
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
        return self::ACAO_OK;
    }

    /** Executa a ação do painel numa transação (repetida uma vez em deadlock) e responde o detalhe atualizado, 404, 422, 409 (pedido mudou) ou 500; e-mails saem depois. */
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
            $this->solicitarEstornos();
            $this->solicitarEstornosDevolucao();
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

    /** Numa transação: trava o pedido (antes das variações), confere a ação contra o estado travado e a aplica; devolve um ACAO_*, só ACAO_OK confirma. */
    private function transitar($acao, $id, $entrada, $validate) {
        $this->notificacoes = [];
        $this->cancelamentos = [];
        $this->estornos = [];
        $this->estornosDevolucao = [];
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
            // A cobrança do Mercado Pago entra nas ações (estorno já solicitado não se pede de novo). Erro: segue ACAO_ERRO.
            if ($pedido !== null && !$this->carregarCobranca($pedido)) {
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
        $this->cancelamentos = [];
        $this->estornos = [];
        $this->estornosDevolucao = [];
        return $resultado;
    }

    /** Pedido do Mercado Pago (PIX automático ou cartão): preenche a cobrança mais recente; false se deu erro no banco. */
    private function carregarCobranca($pedido) {
        if (!$pedido->isMercadoPago()) {
            return true;
        }
        $persistencia = new PersistenciaPagamento();
        $cobranca = $persistencia->getByPedido($pedido->getId());
        if ($cobranca === null && $persistencia->isErro()) {
            return false;
        }
        $pedido->setCobranca($cobranca);
        return true;
    }

    /** Auditoria da ação do painel (confirmar, cancelar, estornar) na transação: situações antes e depois e, no estorno, valor e modo; falha devolve ACAO_ERRO. */
    private function auditarAcao($acao, $id, $antes) {
        if (!isset(self::AUDITORIAS[$acao])) {
            return self::ACAO_OK;
        }
        $persistencia = new PersistenciaPedido();
        $depois = $persistencia->getById($id);
        if ($depois === null) {
            return self::ACAO_ERRO;
        }
        $recorte = $depois->getRecorteAuditoria();
        if ($acao === ModelPedido::ACAO_ESTORNAR) {
            $recorte += ModelPedido::getRecorteEstornoAuditoria($this->estornoCentavos, $this->estornoAutomatico);
        }
        if (!$this->auditarAlteracao(self::AUDITORIAS[$acao], ModelAuditoria::ENTIDADE_PEDIDO, (int) $id, $antes, $recorte)) {
            return self::ACAO_ERRO;
        }
        return self::ACAO_OK;
    }

    /** Auditoria da avaliação ou da recusa da devolução (situação e resumo/justificativa), depois de a devolução mudar. */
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

    /** Aplica a ação do painel ao pedido travado, delegando ao método da ação; devolve um ACAO_*. */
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
            return $this->estornarPagamento($pedido, $idUsuario, $validate);
        }
        if ($acao === ModelPedido::ACAO_ESTORNAR_DEVOLUCAO) {
            return $this->estornarDevolucao($pedido, $idUsuario, $validate);
        }
        if ($acao === ModelPedido::ACAO_TROCAR_DEVOLUCAO) {
            return $this->criarTroca($pedido, $idUsuario, $validate);
        }
        return self::ACAO_ERRO;
    }

    /** Estorno pendente: PIX manual vai a estornado; Mercado Pago (E26) marca a cobrança "solicitando" e o reembolso sai depois do commit; já estornado no provedor só leva o pedido a estornado. */
    private function estornarPagamento($pedido, $idUsuario, $validate) {
        $cobranca = $pedido->getCobranca();
        $novo = clone $pedido;
        $novo->setPagamentoSituacao(ModelPedido::PAGAMENTO_ESTORNADO);
        $this->estornoAutomatico = $pedido->isMercadoPago() && $cobranca !== null && $cobranca->isEstornavel();
        $this->estornoCentavos = Dinheiro::paraCentavos($pedido->getTotal());
        if (!$this->estornoAutomatico) {
            return $this->mudar($pedido, $novo, self::DESCRICAO_ESTORNO_MANUAL, null, $idUsuario);
        }
        $this->estornoCentavos = $cobranca->getValorCentavos();
        if ($cobranca->isEstornado()) {
            return $this->mudar($pedido, $novo, self::DESCRICAO_ESTORNO_CONFIRMADO, null, $idUsuario);
        }
        if (!MercadoPago::isConfigurado()) {
            $validate->addError("acao", self::MENSAGEM_ESTORNO_INDISPONIVEL);
            return self::ACAO_RECUSADA;
        }
        $persistenciaPagamento = new PersistenciaPagamento();
        $linhas = $persistenciaPagamento->transicionarEstorno($cobranca, ModelPagamento::ESTORNO_SOLICITANDO);
        if ($linhas === null) {
            return self::ACAO_ERRO;
        }
        if ($linhas !== 1) {
            return self::ACAO_MUDOU;
        }
        $persistenciaHistorico = new PersistenciaHistorico();
        if (!$persistenciaHistorico->registrar($pedido->getId(), $pedido->getSituacao(), self::DESCRICAO_ESTORNO_SOLICITADO, $idUsuario)) {
            return self::ACAO_ERRO;
        }
        $this->estornos[] = (int) $cobranca->getId();
        return self::ACAO_OK;
    }

    /** Depois do commit do estornar: pede o reembolso total de cada cobrança marcada; aceito = "solicitado", já estornado confirma na hora, falhou = "falha". */
    private function solicitarEstornos() {
        $estornos = $this->estornos;
        $this->estornos = [];
        $persistencia = new PersistenciaPagamento();
        $mercadoPago = new MercadoPago();
        foreach ($estornos as $idCobranca) {
            $cobranca = $persistencia->getById($idCobranca);
            if ($cobranca === null || (int) $cobranca->getEstornoSituacao() !== ModelPagamento::ESTORNO_SOLICITANDO) {
                continue;
            }
            $resultado = $mercadoPago->estornar($cobranca);
            if ($resultado === null) {
                $this->registrarFalhaEstorno($cobranca);
                continue;
            }
            if ($resultado->getEstornoProvedor() === ModelPagamento::ESTORNO_ESTORNADO) {
                $this->confirmarEstorno($cobranca);
                continue;
            }
            if ($persistencia->transicionarEstorno($cobranca, ModelPagamento::ESTORNO_SOLICITADO) === null) {
                Log::erro("Não foi possível gravar o estorno solicitado da cobrança " . (int) $cobranca->getId() . ".");
            }
        }
    }

    /** Estorno falhou: numa transação (pedido travado antes), a cobrança vai de "solicitando" a "falha" com a linha do tempo; erro só vai para o Log. */
    private function registrarFalhaEstorno($cobranca) {
        if (!Conexao::iniciarTransacao()) {
            return;
        }
        try {
            $persistencia = new PersistenciaPedido();
            $pedido = $persistencia->bloquear($cobranca->getIdPedido());
            $persistenciaPagamento = new PersistenciaPagamento();
            $persistenciaHistorico = new PersistenciaHistorico();
            if ($pedido !== null && $persistenciaPagamento->transicionarEstorno($cobranca, ModelPagamento::ESTORNO_FALHA) === 1
                && $persistenciaHistorico->registrar($pedido->getId(), $pedido->getSituacao(), self::DESCRICAO_ESTORNO_FALHA, null)
                && Conexao::confirmarTransacao()) {
                return;
            }
        } catch (Throwable $ex) {
            Log::erro("Erro ao gravar a falha do estorno do pedido " . (int) $cobranca->getIdPedido(), $ex);
        }
        Conexao::desfazerTransacao();
    }

    /** Estorno total confirmado no provedor: cobrança e pedido vão a estornado com linha do tempo do Sistema e e-mail; repetir não muda nada; false se deu erro. */
    private function confirmarEstorno($cobranca) {
        for ($tentativa = 1; $tentativa <= self::TENTATIVAS; $tentativa++) {
            $ok = $this->gravarConfirmacaoEstorno($cobranca);
            if ($ok || !Conexao::isDeadlock()) {
                return $ok;
            }
        }
        return false;
    }

    /** Transação (pedido travado) que grava a confirmação do estorno da cobrança e guarda os e-mails para depois do commit; false se deu erro. */
    private function gravarConfirmacaoEstorno($cobranca) {
        $anteriores = $this->notificacoes;
        if (!Conexao::iniciarTransacao()) {
            return false;
        }
        try {
            $persistencia = new PersistenciaPedido();
            $pedido = $persistencia->bloquear($cobranca->getIdPedido());
            if ($pedido !== null && $persistencia->carregarItens([$pedido]) !== null
                && $this->aplicarConfirmacaoEstorno($pedido, $cobranca->getId()) && Conexao::confirmarTransacao()) {
                return true;
            }
        } catch (Throwable $ex) {
            Log::erro("Erro ao confirmar o estorno do pedido " . (int) $cobranca->getIdPedido(), $ex);
        }
        Conexao::desfazerTransacao();
        $this->notificacoes = $anteriores;
        return false;
    }

    /** Com o pedido travado: cobrança aprovada vai a estornado (condicional) e o pedido em estorno pendente a estornado; casos fora disso só linha do tempo e Log. */
    private function aplicarConfirmacaoEstorno($pedido, $idCobranca) {
        $persistenciaPagamento = new PersistenciaPagamento();
        $atual = $persistenciaPagamento->getById($idCobranca);
        if ($atual === null) {
            return false;
        }
        if (!$atual->isAprovado()) {
            Log::erro("Mercado Pago: estorno de uma cobrança não aprovada no pedido " . (int) $pedido->getId() . "; ignorado.");
            return true;
        }
        $estornouAgora = false;
        if (!$atual->isEstornado()) {
            if ($persistenciaPagamento->transicionarEstorno($atual, ModelPagamento::ESTORNO_ESTORNADO) !== 1) {
                return false;
            }
            $estornouAgora = true;
        }
        if ((int) $pedido->getPagamentoSituacao() === ModelPedido::PAGAMENTO_ESTORNO_PENDENTE) {
            $novo = clone $pedido;
            $novo->setPagamentoSituacao(ModelPedido::PAGAMENTO_ESTORNADO);
            return $this->mudar($pedido, $novo, self::DESCRICAO_ESTORNO_CONFIRMADO, ModelNotificacao::EVENTO_ESTORNADO, null) === self::ACAO_OK;
        }
        if ($estornouAgora && (int) $pedido->getPagamentoSituacao() === ModelPedido::PAGAMENTO_APROVADO
            && !$this->isEstornoDeDevolucao($pedido->getId())) {
            Log::erro("Mercado Pago: pedido " . (int) $pedido->getId() . " estornado fora do painel com o pagamento aprovado.");
            $persistenciaHistorico = new PersistenciaHistorico();
            return $persistenciaHistorico->registrar($pedido->getId(), $pedido->getSituacao(), self::DESCRICAO_ESTORNO_FORA, null);
        }
        return true;
    }

    /** Confirma o pagamento: baixa o físico das variações travadas se há disponível, senão vai para revisão (aprovado, sem baixa); apaga as reservas nos dois casos. */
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
        // Cupom (E52): pago depois da expiração, o uso liberado volta a contar (a compra foi paga, mesmo acima do limite).
        $persistenciaResgate = new PersistenciaResgate();
        if ($resultado === self::ACAO_OK && !$persistenciaResgate->reativarPorPedido((int) $pedido->getId())) {
            $resultado = self::ACAO_ERRO;
        }
        return $resultado;
    }

    /** Revisão: com estoque livre agora baixa o físico e o pedido fica pago (e-mail de pagamento); senão 422 sem mudar nada. */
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

    /** Cancelamento pelo estado travado: aguardando apaga a reserva, pago devolve o estoque (estorno pendente), revisão só deixa o estorno pendente. */
    private function cancelarPedido($pedido, $idUsuario) {
        $novo = clone $pedido;
        $novo->setSituacao(ModelPedido::SITUACAO_CANCELADO)->setCanceladoEm(DateUtils::currentDateTime());
        if ($pedido->isAguardando()) {
            $resultado = $this->mudar($pedido, $novo, "Pedido cancelado pela loja", ModelNotificacao::EVENTO_CANCELADO, $idUsuario);
            $persistenciaReserva = new PersistenciaReserva();
            if ($resultado === self::ACAO_OK && !$persistenciaReserva->removerPorPedidos([(int) $pedido->getId()])) {
                return self::ACAO_ERRO;
            }
            // Cupom (E52): cancelado antes do pagamento, o uso volta a valer para outros pedidos.
            $persistenciaResgate = new PersistenciaResgate();
            if ($resultado === self::ACAO_OK && !$persistenciaResgate->liberarPorPedidos([(int) $pedido->getId()])) {
                return self::ACAO_ERRO;
            }
            // O PIX automático ainda aberto deixa de valer aqui; a order é cancelada no provedor depois do commit.
            $persistenciaPagamento = new PersistenciaPagamento();
            if ($resultado === self::ACAO_OK && (!$this->anotarCancelamentos([(int) $pedido->getId()])
                || !$persistenciaPagamento->encerrarPorPedidos([(int) $pedido->getId()], ModelPagamento::SITUACAO_RECUSADO))) {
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

    /** Devolução: o item chegou à loja; se o envio não estava em devolução, faz a ação "devolucao" junto; o estoque não muda. */
    private function confirmarRecebimento($pedido, $idUsuario) {
        // Devolução por item (E45): o estorno é só dos itens aceitos, depois da avaliação; o pedido não vai a estorno pendente.
        if (!$pedido->getDevolucao()->isPorItem() && $pedido->isAcaoPermitida(ModelPedido::ACAO_DEVOLUCAO)) {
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

    /** Devolução recebida: quantidade_<id do item> unidades voltam ao estoque (o resto é avaria), uma entrada por variação, e a devolução conclui com o resumo. */
    private function registrarAvaliacao($pedido, $idUsuario, $validate) {
        if ($pedido->getDevolucao()->isPorItem()) {
            return $this->registrarAvaliacaoPorItem($pedido, $idUsuario, $validate);
        }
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
        $resultado = $this->devolverAoEstoque($pedido, $devolucao, $quantidades, $idUsuario, $validate);
        if ($resultado !== self::ACAO_OK) {
            return $resultado;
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

    /** Devolução fora das regras: a justificativa obrigatória vai ao cliente por e-mail; o estorno pendente, se houver, continua com o administrador. */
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

    /** Grava a transição condicional da devolução, a linha do tempo e o e-mail do evento (enviado após o commit); ACAO_MUDOU se ela já tinha mudado. */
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

    /** Postagem: fora da retirada exige o rastreio; na retirada o pedido fica pronto para retirada; e-mail de envio. */
    protected function postarPedido($pedido, $entrada, $idUsuario, $validate) {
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

    /** Grava a transição condicional, a linha do tempo (autor admin ou null = Sistema) e o e-mail do evento; ACAO_MUDOU se o pedido não estava mais no estado lido. */
    protected function mudar($atual, $novo, $descricao, $evento, $idUsuario) {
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

    /** Unidades do pedido por variação (id => soma); item de variação excluída fica fora. */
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

    /** Trava as variações dos itens (FOR UPDATE, id crescente, pedido já travado) e devolve o mapa id => variação, ou null se deu erro. */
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

    /** Cada item cabe no disponível para este pedido (físico menos reservas dos outros)? Item sem variação é false; null se deu erro. */
    private function isEstoqueSuficiente($pedido, $variacoes) {
        foreach ($pedido->getItens() as $item) {
            if ($item->getIdVariacao() === null || !isset($variacoes[(int) $item->getIdVariacao()])) {
                return false;
            }
        }
        $quantidades = $this->getQuantidadesPorVariacao($pedido);
        $persistenciaReserva = new PersistenciaReserva();
        $reservado = $persistenciaReserva->getReservadoPorVariacao(array_keys($quantidades), $pedido->getId(), true);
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

    /** Baixa (saída) ou devolve (entrada) o físico de cada variação já travada e grava a movimentação com o saldo; false se algo falhou. */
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

    /** Fotografia do item do carrinho: produto, SKU, cor, tamanho, capa e preços (cobrado e normal) lidos agora do cadastro. */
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
        $custo = $produto->getCustoCentavos();
        if ($custo !== null) {
            $itemPedido->setCusto(Dinheiro::paraTexto($custo));
        }
        $itemPedido->setQuantidade($quantidade);
        $itemPedido->setSubtotal(Dinheiro::paraTexto(Dinheiro::multiplicar($preco, $quantidade)));
        return $itemPedido;
    }

    /** Relê o pedido recém-gravado (datas do banco); se a leitura falhar, devolve o que foi gravado. */
    private function recarregar($pedido) {
        $persistencia = new PersistenciaPedido();
        $gravado = $persistencia->getById($pedido->getId());
        if ($gravado === null || $persistencia->carregarItens([$gravado]) === null) {
            return $pedido;
        }
        return $gravado;
    }

    /** Responde o pedido com itens, devolução, entrega, avaliações e, no cartão, a última cobrança; 500 se algum carregamento falhar. */
    protected function responderPedido($pedido, $status) {
        $persistencia = new PersistenciaPedido();
        if ($persistencia->carregarItens([$pedido]) === null || !$this->carregarDevolucao($pedido, false)
            || !$this->carregarEntrega($pedido, false)) {
            $this->responderErroInterno();
            return;
        }
        // E54: a avaliação de cada item e se ele já pode ser avaliado (para tirar a avaliação, apague este bloco).
        $persistenciaAvaliacao = new PersistenciaAvaliacao();
        if ($persistenciaAvaliacao->carregarNosItens([$pedido]) === null) {
            $this->responderErroInterno();
            return;
        }
        // Cartão: a última cobrança (situação, bandeira, final, parcelas e o texto da recusa) vai junto, para a tela decidir.
        if ($pedido->isCartao()) {
            $persistenciaPagamento = new PersistenciaPagamento();
            $cobranca = $persistenciaPagamento->getByPedido($pedido->getId());
            if ($cobranca === null && $persistenciaPagamento->isErro()) {
                $this->responderErroInterno();
                return;
            }
            if ($cobranca !== null) {
                $pedido->setCobranca($cobranca->setPedidoSituacao($pedido->getSituacaoAtual()));
            }
        }
        $this->responderSucesso($pedido, $status);
    }

    /** Etiqueta do Melhor Envio (E29) com os eventos: no painel a mais recente (com custo e ações), para o cliente só a não cancelada; false se deu erro. */
    protected function carregarEntrega($pedido, $painel) {
        $persistencia = new PersistenciaEntrega();
        $entrega = $persistencia->getAtual($pedido->getId());
        if ($entrega === null && $persistencia->isErro()) {
            return false;
        }
        if ($entrega !== null && !$painel && !$entrega->isAtiva()) {
            $entrega = null;
        }
        if ($entrega !== null) {
            $persistenciaRastreio = new PersistenciaRastreio();
            $eventos = $persistenciaRastreio->getByEntrega($entrega->getId());
            if ($eventos === null) {
                return false;
            }
            $entrega->setEventos($eventos)->setPainel($painel);
        }
        $pedido->setEntrega($entrega);
        if ($painel) {
            $funcionalidade = new PersistenciaFuncionalidade();
            $pedido->setEtiquetaLigada($funcionalidade->isAtiva(ModelFuncionalidade::CHAVE_ETIQUETA));
        }
        return true;
    }

    /** Itens pedidos, fotos e o pedido de troca (se criado) da devolução (E45); false se deu erro no banco. */
    private function carregarDetalhesDevolucao($pedido, $devolucao) {
        $persistenciaSolicitacao = new PersistenciaSolicitacao();
        $solicitacoes = $persistenciaSolicitacao->getByDevolucao($devolucao->getId());
        $persistenciaFoto = new PersistenciaFoto();
        $fotos = $persistenciaFoto->getByDevolucao($devolucao->getId());
        $persistenciaPedido = new PersistenciaPedido();
        $troca = $persistenciaPedido->getByOriginal($pedido->getId());
        if ($solicitacoes === null || $fotos === null || ($troca === null && $persistenciaPedido->isErro())) {
            return false;
        }
        $devolucao->setSolicitacoes($solicitacoes)->setFotos($fotos);
        if ($troca !== null) {
            $devolucao->setIdTroca((int) $troca->getId());
        }
        return true;
    }

    /** Preenche a devolução do pedido (null se não tem); interno inclui a observação da avaliação (painel); false se deu erro. */
    private function carregarDevolucao($pedido, $interno) {
        $persistencia = new PersistenciaDevolucao();
        $devolucao = $persistencia->getByPedido($pedido->getId());
        if ($devolucao === null && $persistencia->isErro()) {
            return false;
        }
        if ($devolucao !== null) {
            $devolucao->setInterno($interno);
            if (!$this->carregarDetalhesDevolucao($pedido, $devolucao)) {
                return false;
            }
        }
        $pedido->setDevolucao($devolucao);
        // F03: sem a funcionalidade "trocas" o cliente só vê o arrependimento (o botão "Solicitar devolução ou troca" some)
        $funcionalidade = new PersistenciaFuncionalidade();
        $pedido->setSolicitacaoLigada($funcionalidade->isAtiva(ModelFuncionalidade::CHAVE_TROCAS));
        return true;
    }

}
