<?php

namespace Controller;

use Model\ModelCotacao;
use Model\ModelHistorico;
use Model\ModelItem;
use Model\ModelNotificacao;
use Model\ModelPedido;
use Model\ModelReserva;
use Model\ModelTransportadora;
use Persistencia\PersistenciaCarrinho;
use Persistencia\PersistenciaConta;
use Persistencia\PersistenciaHistorico;
use Persistencia\PersistenciaItem;
use Persistencia\PersistenciaNotificacao;
use Persistencia\PersistenciaPedido;
use Persistencia\PersistenciaRecebimento;
use Persistencia\PersistenciaReserva;
use Persistencia\PersistenciaVariacao;
use Throwable;
use Utils\Ambiente;
use Utils\Conexao;
use Utils\DateUtils;
use Utils\Dinheiro;
use Utils\HttpStatus;
use Utils\Log;
use Utils\Sanitizacao;
use Utils\Validate;

/**
 * Pedido do cliente logado com e-mail confirmado: lê o carrinho do cookie, recalcula preços e frete no servidor e, numa
 * transação com as variações travadas, grava a fotografia do pedido (com o meio de pagamento e a conta PIX) e dos itens e
 * reserva o estoque por 2 h e abre a linha do tempo (historico). O cliente só vê os próprios pedidos; o painel (administrador)
 * lista e detalha todos.
 * Estende o ControllerFrete para cotar de novo com a mesma lógica da tela do carrinho.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ControllerPedido extends ControllerFrete {

    const MENSAGEM_NAO_VERIFICADO = "Confirme seu e-mail para finalizar a compra.";
    const MENSAGEM_FRETE = "Calcule o frete novamente.";
    const MENSAGEM_CARRINHO_VAZIO = "Seu carrinho está vazio.";
    const MENSAGEM_ERRO_PEDIDO = "Não foi possível finalizar o pedido. Tente novamente.";
    const MENSAGEM_RECEBIMENTO = "Esta forma de pagamento não está mais disponível. Escolha outra.";
    const MENSAGEM_PEDIDO_NAO_ENCONTRADO = "Pedido não encontrado.";
    const MENSAGEM_PERIODO = "A data final não pode ser anterior à inicial.";
    const MENSAGEM_DATA = "Informe a data no formato AAAA-MM-DD.";
    // Deadlock: o banco desfaz a transação inteira, que é repetida uma vez.
    const TENTATIVAS = 2;
    const TAMANHO_TEXTO_FRETE = 60;

    // A última gravação bateu na chave única (id_usuario, chave): outra requisição com a mesma chave criou o pedido.
    private $duplicado = false;

    // E-mail "pedido recebido" gravado na transação do pedido; só é enviado depois do commit.
    private $notificacao = null;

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
     * o vencido conta como expirado) e o período de/ate (AAAA-MM-DD, ate inclusive). Sem ordem pedida, do mais novo ao mais antigo.
     */
    public function listarPainel() {
        $pagina = $this->lerPagina(PersistenciaPedido::ORDENS);
        if ($pagina === null) {
            return;
        }
        $validate = new Validate();
        $situacao = $this->lerSituacaoFiltro($validate);
        $de = $this->lerDataFiltro("de", $validate);
        $ate = $this->lerDataFiltro("ate", $validate);
        if ($de !== null && $ate !== null && $de > $ate) {
            $validate->addError("ate", self::MENSAGEM_PERIODO);
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaPedido();
        $pedidos = $persistencia->carregarItens($persistencia->getPagina($situacao, $de, $ate, $pagina));
        if ($pedidos === null) {
            $this->responderErroInterno();
            return;
        }
        foreach ($pedidos as $pedido) {
            $pedido->setResumido(true);
        }
        $this->responderPagina($pedidos, $pagina);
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
        if ($historico === null || $notificacoes === null || $persistencia->carregarItens([$pedido]) === null) {
            $this->responderErroInterno();
            return;
        }
        $pedido->setHistorico($historico);
        $pedido->setNotificacoes($notificacoes);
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
     * devolve o pedido já criado (200); senão 201.
     */
    public function criar() {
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

        $chaveCarrinho = $this->getChaveCarrinho();
        $itens = $this->carregarCarrinho($chaveCarrinho);
        if ($itens === null) {
            $this->responderErroInterno();
            return;
        }
        if (count($itens) === 0) {
            $validate->addError("carrinho", self::MENSAGEM_CARRINHO_VAZIO);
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
            $gravado = $this->gravar($pedido, $itens, $chaveCarrinho, $validate);
            if ($gravado === null && !Conexao::isDeadlock()) {
                break;
            }
        }

        if ($gravado !== null) {
            $this->responderCriado($this->recarregar($gravado));
            $this->enviarNotificacao();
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
     * confere o disponível de cada item e grava pedido (com a fotografia do pagamento), itens e reservas, tirando os itens do carrinho. Retorna o pedido gravado, ou null
     * (regra violada vai para o Validate; chave repetida marca duplicado; deadlock fica em Conexao::isDeadlock).
     */
    private function gravar($pedido, $itens, $chaveCarrinho, $validate) {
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
            $persistenciaCarrinho = new PersistenciaCarrinho();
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
            if ($travadas !== null && $persistenciaCarrinho->carregarRelacionamentos($itens) !== null) {
                $this->conferirItens($itens, $validate);
                if ($validate->check() && $this->gravarDados($pedido, $itens, $chaveCarrinho) && Conexao::confirmarTransacao()) {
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
     * carrinho. Retorna false se algo falhou (a transação é desfeita por quem chamou).
     */
    private function gravarDados($pedido, $itens, $chaveCarrinho) {
        $expiraEm = DateUtils::currentDateTimeMaisMinutos(ModelPedido::MINUTOS_RESERVA);
        $itensPedido = [];
        foreach ($itens as $item) {
            $itensPedido[] = $this->montarItem($item);
        }
        $pedido->setItens($itensPedido);
        $pedido->calcularTotais(Dinheiro::paraCentavos($pedido->getFrete()));
        $pedido->setSituacao(ModelPedido::SITUACAO_AGUARDANDO);
        $pedido->setExpiraEm($expiraEm);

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

        $persistenciaCarrinho = new PersistenciaCarrinho();
        return $persistenciaCarrinho->removerItens($chaveCarrinho, $idsVariacao);
    }

    /**
     * Depois do commit e da resposta ao cliente (onde o servidor deixa terminar a resposta antes), envia o e-mail do pedido.
     * Falha de envio fica na lista do painel para reenvio e nunca afeta o pedido.
     */
    private function enviarNotificacao() {
        if ($this->notificacao === null) {
            return;
        }
        Ambiente::encerrarResposta();
        $controllerNotificacao = new ControllerNotificacao();
        $controllerNotificacao->enviar($this->notificacao);
    }

    /**
     * Fotografia do item do carrinho: produto, SKU, cor, tamanho, capa e preços (cobrado e normal) lidos agora do cadastro.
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
        if ($persistencia->carregarItens([$pedido]) === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($pedido, $status);
    }

}
