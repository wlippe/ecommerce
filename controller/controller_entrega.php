<?php

namespace Controller;

use Model\ModelAuditoria;
use Model\ModelEntrega;
use Model\ModelEvento;
use Model\ModelPedido;
use Persistencia\PersistenciaEntrega;
use Persistencia\PersistenciaEvento;
use Persistencia\PersistenciaHistorico;
use Persistencia\PersistenciaLoja;
use Persistencia\PersistenciaPedido;
use Persistencia\PersistenciaProduto;
use Persistencia\PersistenciaRastreio;
use Persistencia\PersistenciaTransportadora;
use Throwable;
use Utils\Conexao;
use Utils\DateUtils;
use Utils\HttpStatus;
use Utils\Json;
use Utils\Log;
use Utils\MelhorEnvio;
use Utils\Validate;

/**
 * Etiqueta e rastreamento pelo Melhor Envio (E29), funcionalidade isolada (rotas /api/pedidos/painel/etiqueta/*,
 * /api/pedidos/rastreio e o webhook /api/webhook/melhorenvio). Gerar: com o pedido travado grava a etiqueta (uma ativa por
 * pedido) e, depois do commit, faz carrinho → compra com o saldo → geração, cada passo por UPDATE condicional; a falha guarda o
 * passo e o "Tentar novamente" confere antes no Melhor Envio onde parou (nunca compra duas vezes). Rastreio (webhook assinado,
 * botão do painel ou a tela do cliente, com limite de frequência): eventos novos na tabela rastreio e, postado ou entregue,
 * as transições postar e entregar do pedido com o autor Sistema (e-mail de envio uma vez). Estende o ControllerPedido para
 * usar as mesmas transições (mudar, postarPedido) e as mesmas respostas do pedido.
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ControllerEntrega extends ControllerPedido {

    const MENSAGEM_NAO_CONFIGURADO = "O Melhor Envio não está configurado (token no config.php).";
    const MENSAGEM_PEDIDO_ETIQUETA = "A etiqueta só vale para pedido pago, ainda não postado e entregue por transportadora.";
    const MENSAGEM_TRANSPORTADORA = "Este pedido não é entregue por uma transportadora do Melhor Envio. Registre a postagem à mão.";
    const MENSAGEM_LOJA = "Preencha os dados legais da loja (razão social, CPF/CNPJ, endereço completo, e-mail e telefone) em Personalizar site → Dados legais.";
    const MENSAGEM_PRODUTO = "Um produto do pedido foi excluído do cadastro: registre a postagem à mão.";
    const MENSAGEM_SERVICO = "Informe o código do serviço no Melhor Envio (ex.: 1 PAC, 2 SEDEX dos Correios).";
    const MENSAGEM_SERVICO_ACEITO = "Este serviço não está entre os aceitos pela transportadora.";
    const MENSAGEM_JA_TEM = "Este pedido já tem uma etiqueta. Cancele-a antes de gerar outra.";
    const MENSAGEM_ANDAMENTO = "A etiqueta está sendo gerada. Aguarde alguns instantes e atualize.";
    const MENSAGEM_SEM_ETIQUETA = "Este pedido não tem etiqueta do Melhor Envio.";
    const MENSAGEM_IMPRIMIR = "A etiqueta só pode ser impressa depois de gerada e antes da postagem.";
    const MENSAGEM_IMPRESSAO_FALHA = "Não foi possível obter a etiqueta para impressão no Melhor Envio. Tente novamente.";
    const MENSAGEM_CANCELAR = "A etiqueta não pode ser cancelada agora (já postada, cancelada ou sendo gerada).";
    const MENSAGEM_CANCELAR_POSTADA = "A etiqueta já foi postada e não pode mais ser cancelada.";
    const MENSAGEM_CANCELAR_FALHA = "O Melhor Envio não cancelou a etiqueta agora. Tente novamente em instantes.";
    const MENSAGEM_CANCELADA_PROVEDOR = "A etiqueta foi cancelada no Melhor Envio. Gere outra.";
    const MENSAGEM_RASTREIO = "Esta etiqueta não pode ser rastreada agora (ainda não foi paga, já foi entregue ou foi cancelada).";
    const MENSAGEM_RASTREIO_RECENTE = "O rastreio foi consultado há instantes. Aguarde alguns segundos.";
    const MENSAGEM_RASTREIO_FALHA = "Não foi possível consultar o Melhor Envio agora. Tente novamente em instantes.";
    const MENSAGEM_ERRO = "Não foi possível atualizar a etiqueta. Tente novamente.";
    const DESCRICAO_GERADA = "Etiqueta do Melhor Envio gerada";
    const DESCRICAO_CANCELADA = "Etiqueta do Melhor Envio cancelada";
    const DESCRICAO_ENTREGUE = "Pedido entregue (rastreio do Melhor Envio)";
    const SEPARADOR_SERVICO = " · ";
    const PREFIXO_EVENTO_EXTERNO = "me-";

    // Mensagem do último fluxo que não terminou (falha de um passo ou etiqueta cancelada no provedor) e o status da resposta.
    private $mensagemFluxo = null;
    private $statusFluxo = HttpStatus::SERVICE_UNAVAILABLE;

    // Preparação da etiqueta: a loja (dados legais completos), os produtos dos itens (id => ModelProduto) e o serviço escolhido.
    private $loja = null;
    private $produtos = [];
    private $servico = null;

    /**
     * Painel, POST id, servico?: gera a etiqueta do pedido ou continua a que ficou em falha ou parada no meio; responde o detalhe.
     * 404; 422 (regra, loja incompleta, serviço, já tem etiqueta); 409 (mudou); 503 (sem token ou falha num passo: "Tentar novamente").
     */
    public function gerarEtiqueta() {
        $id = $this->getInteiro("id");
        $pedido = $this->lerPedidoPainel($id);
        if ($pedido === null) {
            return;
        }
        if (!MelhorEnvio::isConfigurado()) {
            $this->responderErro(self::MENSAGEM_NAO_CONFIGURADO, HttpStatus::SERVICE_UNAVAILABLE);
            return;
        }
        $validate = new Validate();
        $preparado = $this->preparar($pedido, $this->getInteiro("servico"), $validate);
        if ($preparado === null) {
            $this->responderErroInterno();
            return;
        }
        if (!$preparado) {
            $this->responderErroValidacao($validate);
            return;
        }

        $entrega = null;
        $resultado = self::ACAO_ERRO;
        for ($tentativa = 1; $tentativa <= self::TENTATIVAS; $tentativa++) {
            $validate = new Validate();
            $resultado = $this->gravarEtiqueta($pedido, $validate);
            if ($resultado !== self::ACAO_ERRO || !Conexao::isDeadlock()) {
                break;
            }
        }
        if ($resultado === self::ACAO_RECUSADA) {
            $this->responderErroValidacao($validate);
            return;
        }
        if ($resultado === self::ACAO_MUDOU) {
            $this->responderErro(self::MENSAGEM_MUDOU, HttpStatus::CONFLICT);
            return;
        }
        if ($resultado !== self::ACAO_OK) {
            $this->responderErro(self::MENSAGEM_ERRO, HttpStatus::INTERNAL_SERVER_ERROR);
            return;
        }
        $persistencia = new PersistenciaEntrega();
        $entrega = $persistencia->getAtual($pedido->getId());
        if ($entrega === null) {
            $this->responderErroInterno();
            return;
        }
        if (!$this->executarFluxo($entrega, $pedido)) {
            $this->responderErro($this->mensagemFluxo, $this->statusFluxo);
            return;
        }
        $this->responderDetalhePainel($pedido->getId());
    }

    /**
     * Painel, POST id: pede ao Melhor Envio a URL do PDF da etiqueta (gerada ou já impressa), guarda e responde o detalhe com
     * entrega.etiquetaUrl para a tela abrir em outra aba. 404; 422 fora da situação; 503 Melhor Envio fora.
     */
    public function imprimirEtiqueta() {
        $pedido = $this->lerPedidoPainel($this->getInteiro("id"));
        if ($pedido === null) {
            return;
        }
        $entrega = $this->lerEntregaPainel($pedido, self::MENSAGEM_IMPRIMIR);
        if ($entrega === null) {
            return;
        }
        if (!$entrega->isImprimivel()) {
            $this->recusar("id", self::MENSAGEM_IMPRIMIR);
            return;
        }
        $melhorEnvio = new MelhorEnvio();
        $url = $melhorEnvio->imprimir($entrega);
        if ($url === null) {
            $this->responderErro(self::MENSAGEM_IMPRESSAO_FALHA, HttpStatus::SERVICE_UNAVAILABLE);
            return;
        }
        $novo = clone $entrega;
        $novo->setEtiqueta($url)->setSituacao(ModelEntrega::SITUACAO_IMPRESSA);
        $persistencia = new PersistenciaEntrega();
        $linhas = $persistencia->transicionar($entrega, $novo);
        if ($linhas === null) {
            $this->responderErroInterno();
            return;
        }
        if ($linhas !== 1) {
            $this->responderErro(self::MENSAGEM_MUDOU, HttpStatus::CONFLICT);
            return;
        }
        $this->responderDetalhePainel($pedido->getId());
    }

    /**
     * Painel, POST id: cancela a etiqueta antes da postagem; paga no Melhor Envio, pede o cancelamento lá e audita entrega.cancelar.
     * No carrinho ou sem id lá, cancela só aqui; já postada lá, aplica o rastreio e responde 422.
     */
    public function cancelarEtiqueta() {
        $pedido = $this->lerPedidoPainel($this->getInteiro("id"));
        if ($pedido === null) {
            return;
        }
        $entrega = $this->lerEntregaPainel($pedido, self::MENSAGEM_CANCELAR);
        if ($entrega === null) {
            return;
        }
        if (!$entrega->isCancelavel()) {
            $this->recusar("id", self::MENSAGEM_CANCELAR);
            return;
        }
        $paga = false;
        if ($entrega->getExterno() !== null) {
            if (!MelhorEnvio::isConfigurado()) {
                $this->responderErro(self::MENSAGEM_NAO_CONFIGURADO, HttpStatus::SERVICE_UNAVAILABLE);
                return;
            }
            $melhorEnvio = new MelhorEnvio();
            $lida = $melhorEnvio->rastrear($entrega);
            if ($lida === null) {
                $this->responderErro(self::MENSAGEM_CANCELAR_FALHA, HttpStatus::SERVICE_UNAVAILABLE);
                return;
            }
            $situacao = $lida->getSituacaoProvedor();
            if ($situacao === ModelEntrega::SITUACAO_POSTADA || $situacao === ModelEntrega::SITUACAO_ENTREGUE) {
                $this->aplicarConsulta($entrega, $lida);
                $this->enviarNotificacoes();
                $this->recusar("id", self::MENSAGEM_CANCELAR_POSTADA);
                return;
            }
            // Status desconhecido ou etiqueta daqui já paga: trata como paga, para não perder o saldo cancelando só aqui.
            $paga = false;
            if ($situacao !== ModelEntrega::SITUACAO_CANCELADA) {
                if ($situacao === null || $situacao >= ModelEntrega::SITUACAO_PAGA || $entrega->getOrdem() >= ModelEntrega::SITUACAO_PAGA) {
                    $paga = true;
                }
            }
            if ($paga && !$melhorEnvio->cancelar($entrega)) {
                $this->responderErro(self::MENSAGEM_CANCELAR_FALHA, HttpStatus::SERVICE_UNAVAILABLE);
                return;
            }
        }
        if (!$this->gravarCancelamento($entrega, $paga, $this->getIdUsuarioLogado())) {
            $this->responderErro(self::MENSAGEM_MUDOU, HttpStatus::CONFLICT);
            return;
        }
        $this->responderDetalhePainel($pedido->getId());
    }

    /**
     * Painel, POST id: "Consultar rastreio" relê a etiqueta no Melhor Envio e aplica como o webhook (eventos, postado, entregue).
     * No máximo uma consulta a cada SEGUNDOS_CONSULTA_PAINEL. 404; 422 sem etiqueta rastreável; 429; 503.
     */
    public function consultarRastreio() {
        $pedido = $this->lerPedidoPainel($this->getInteiro("id"));
        if ($pedido === null) {
            return;
        }
        $entrega = $this->lerEntregaPainel($pedido, self::MENSAGEM_RASTREIO);
        if ($entrega === null) {
            return;
        }
        if (!$entrega->isConsultavel()) {
            $this->recusar("id", self::MENSAGEM_RASTREIO);
            return;
        }
        if (!MelhorEnvio::isConfigurado()) {
            $this->responderErro(self::MENSAGEM_NAO_CONFIGURADO, HttpStatus::SERVICE_UNAVAILABLE);
            return;
        }
        $persistencia = new PersistenciaEntrega();
        $reservada = $persistencia->reservarConsulta($entrega->getId(), ModelEntrega::SEGUNDOS_CONSULTA_PAINEL);
        if ($reservada === null) {
            $this->responderErroInterno();
            return;
        }
        if ($reservada !== 1) {
            $this->responderErro(self::MENSAGEM_RASTREIO_RECENTE, HttpStatus::TOO_MANY_REQUESTS);
            return;
        }
        $melhorEnvio = new MelhorEnvio();
        $lida = $melhorEnvio->rastrear($entrega);
        if ($lida === null || !$this->aplicarConsulta($entrega, $lida)) {
            $this->responderErro(self::MENSAGEM_RASTREIO_FALHA, HttpStatus::SERVICE_UNAVAILABLE);
            return;
        }
        $this->responderDetalhePainel($pedido->getId());
        $this->enviarNotificacoes();
    }

    /**
     * Cliente, GET ?id=N: o pedido do cliente (como o detalhe) depois de conferir o rastreio no Melhor Envio, no máximo uma vez
     * a cada ModelEntrega::SEGUNDOS_CONSULTA por etiqueta; falha do provedor não muda a resposta (só o Log). 404 de outro cliente.
     */
    public function rastreio() {
        $pedido = $this->lerPedidoDoCliente($this->getQueryInteiro("id"));
        if ($pedido === null) {
            return;
        }
        $persistencia = new PersistenciaEntrega();
        $entrega = $persistencia->getAtual($pedido->getId());
        if ($entrega === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($entrega !== null && $entrega->isConsultavel() && MelhorEnvio::isConfigurado()
            && $persistencia->reservarConsulta($entrega->getId(), ModelEntrega::SEGUNDOS_CONSULTA) === 1) {
            $melhorEnvio = new MelhorEnvio();
            $lida = $melhorEnvio->rastrear($entrega);
            if ($lida !== null && $this->aplicarConsulta($entrega, $lida)) {
                $relido = $this->lerPedidoDoCliente($pedido->getId());
                if ($relido === null) {
                    return;
                }
                $pedido = $relido;
            }
        }
        $this->responderPedido($pedido, HttpStatus::OK);
        $this->enviarNotificacoes();
    }

    /**
     * Webhook do Melhor Envio (público, sem sessão e sem CSRF): 401 sem assinatura válida; registra em evento pelo hash do corpo (repetida = 200).
     * Etiqueta desconhecida ou evento irrelevante = 200; erro técnico = 503, para o Melhor Envio tentar de novo.
     */
    public function receberWebhookMelhorEnvio() {
        $corpo = $this->getRequest()->getCorpo();
        if (!MelhorEnvio::isAssinaturaValida($corpo, $this->getRequest()->getHeader("X-ME-Signature"))) {
            $this->responderErro(self::MENSAGEM_WEBHOOK_ASSINATURA, HttpStatus::UNAUTHORIZED);
            return;
        }
        $json = Json::decode($corpo);
        $evento = $this->montarEventoMelhorEnvio($corpo, $json);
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
            if (!$persistencia->iniciarTentativa($existente->getId(), $existente->getTentativas())) {
                $this->responderErro(self::MENSAGEM_WEBHOOK_ERRO, HttpStatus::SERVICE_UNAVAILABLE);
                return;
            }
            $evento = $existente;
        } else if ($persistencia->insere($evento) === null) {
            $this->responderErro(self::MENSAGEM_WEBHOOK_ERRO, HttpStatus::SERVICE_UNAVAILABLE);
            return;
        }

        $situacao = $this->processarEventoMelhorEnvio($evento, $json);
        $persistencia->concluir($evento->getId(), $situacao, null);
        if ($situacao === ModelEvento::SITUACAO_ERRO) {
            $this->responderErro(self::MENSAGEM_WEBHOOK_ERRO, HttpStatus::SERVICE_UNAVAILABLE);
            return;
        }
        $this->responderSucesso(null);
        $this->enviarNotificacoes();
    }

    /**
     * Registro da notificação só com identificadores: o hash do corpo (a mesma entrega repetida é o mesmo registro), o evento
     * ("order.posted") e o id da etiqueta.
     */
    private function montarEventoMelhorEnvio($corpo, $json) {
        $evento = new ModelEvento();
        $evento->setProvedor(ModelEvento::PROVEDOR_MELHOR_ENVIO);
        $evento->setExterno(self::PREFIXO_EVENTO_EXTERNO . hash("sha256", (string) $corpo));
        if (is_object($json) && isset($json->event) && ModelEvento::isIdentificadorValido($json->event, ModelEvento::TAMANHO_TIPO)) {
            $evento->setTipo($json->event);
        }
        if (is_object($json) && isset($json->data) && is_object($json->data) && isset($json->data->id)
            && ModelEvento::isIdentificadorValido($json->data->id, ModelEvento::TAMANHO_RECURSO)) {
            $evento->setRecurso(strtolower($json->data->id));
        }
        return $evento;
    }

    /**
     * Só eventos de etiqueta (order.*) de uma etiqueta nossa: lê o "data" e aplica como a consulta. Devolve a situação do
     * registro: processado, ignorado ou erro.
     */
    private function processarEventoMelhorEnvio($evento, $json) {
        $tipo = (string) $evento->getTipo();
        if (!str_starts_with($tipo, MelhorEnvio::PREFIXO_EVENTO) || $evento->getRecurso() === null || !is_object($json)
            || !isset($json->data) || !is_object($json->data)) {
            return ModelEvento::SITUACAO_IGNORADO;
        }
        $persistencia = new PersistenciaEntrega();
        $entrega = $persistencia->getByExterno($evento->getRecurso());
        if ($entrega === null && $persistencia->isErro()) {
            return ModelEvento::SITUACAO_ERRO;
        }
        if ($entrega === null) {
            return ModelEvento::SITUACAO_IGNORADO;
        }
        $persistencia->reservarConsulta($entrega->getId(), 0);
        if (!$this->aplicarConsulta($entrega, MelhorEnvio::lerEtiqueta($entrega, $json->data, $tipo))) {
            return ModelEvento::SITUACAO_ERRO;
        }
        return ModelEvento::SITUACAO_PROCESSADO;
    }

    /**
     * Pedido do painel pelo id; responde 404/500 e devolve null quando não dá.
     */
    private function lerPedidoPainel($id) {
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_PEDIDO_NAO_ENCONTRADO);
            return null;
        }
        $persistencia = new PersistenciaPedido();
        $pedido = $persistencia->getById($id);
        if ($pedido === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return null;
        }
        if ($pedido === null) {
            $this->responderNaoEncontrado(self::MENSAGEM_PEDIDO_NAO_ENCONTRADO);
            return null;
        }
        if ($persistencia->carregarItens([$pedido]) === null) {
            $this->responderErroInterno();
            return null;
        }
        return $pedido;
    }

    /**
     * A etiqueta atual (não cancelada) do pedido; sem ela responde 422 com a mensagem da ação e devolve null.
     */
    private function lerEntregaPainel($pedido, $mensagem) {
        $persistencia = new PersistenciaEntrega();
        $entrega = $persistencia->getAtual($pedido->getId());
        if ($entrega === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return null;
        }
        if ($entrega === null || !$entrega->isAtiva()) {
            $this->recusar("id", self::MENSAGEM_SEM_ETIQUETA);
            return null;
        }
        return $entrega;
    }

    /**
     * Registra um erro de validação no campo e responde 422.
     */
    private function recusar($campo, $mensagem) {
        $validate = new Validate();
        $validate->addError($campo, $mensagem);
        $this->responderErroValidacao($validate);
    }

    /**
     * Confere o que a etiqueta precisa (pedido pago e não postado, fora da retirada, Melhor Envio, dados legais da loja, produtos e serviço).
     * Erros vão para o Validate (false); null = erro no banco.
     */
    private function preparar($pedido, $servico, $validate) {
        if ($pedido->isRetirada() || !$pedido->isAcaoPermitida(ModelPedido::ACAO_POSTAR)) {
            $validate->addError("acao", self::MENSAGEM_PEDIDO_ETIQUETA);
            return false;
        }
        $transportadora = null;
        if ($pedido->getIdTransportadora() !== null) {
            $persistenciaTransportadora = new PersistenciaTransportadora();
            $transportadora = $persistenciaTransportadora->getById($pedido->getIdTransportadora());
            if ($transportadora === null && $persistenciaTransportadora->isErro()) {
                return null;
            }
        }
        if ($transportadora === null || !$transportadora->isMelhorEnvio()) {
            $validate->addError("acao", self::MENSAGEM_TRANSPORTADORA);
            return false;
        }

        $persistenciaLoja = new PersistenciaLoja();
        $loja = $persistenciaLoja->getAtual();
        if ($loja === null && $persistenciaLoja->isErro()) {
            return null;
        }
        if (!$this->isLojaCompleta($loja)) {
            $validate->addError("loja", self::MENSAGEM_LOJA);
        }
        $this->loja = $loja;

        $persistenciaProduto = new PersistenciaProduto();
        $this->produtos = [];
        foreach ($pedido->getItens() as $item) {
            $produto = null;
            if ($item->getIdProduto() !== null) {
                $produto = $persistenciaProduto->getById($item->getIdProduto());
                if ($produto === null && $persistenciaProduto->isErro()) {
                    return null;
                }
            }
            if ($produto === null) {
                $validate->addError("itens", self::MENSAGEM_PRODUTO);
                break;
            }
            $this->produtos[(int) $produto->getId()] = $produto;
        }

        // Retomada: o serviço é o da etiqueta já gravada; o informado só vale para uma etiqueta nova.
        $persistencia = new PersistenciaEntrega();
        $atual = $persistencia->getAtual($pedido->getId());
        if ($atual === null && $persistencia->isErro()) {
            return null;
        }
        if ($atual !== null && $atual->isAtiva()) {
            $servico = (int) $atual->getServico();
        }
        if (($servico === null || $servico < 1) && count($transportadora->getListaServicos()) === 1) {
            $servico = $transportadora->getListaServicos()[0];
        }
        if ($servico === null || $servico < 1) {
            $validate->addError("servico", self::MENSAGEM_SERVICO);
        } else if (!$transportadora->isServicoAceito($servico)) {
            $validate->addError("servico", self::MENSAGEM_SERVICO_ACEITO);
        }
        $this->servico = $servico;
        return $validate->check();
    }

    /**
     * Confere se a loja tem todos os dados legais exigidos para ser remetente da etiqueta.
     */
    private function isLojaCompleta($loja) {
        if ($loja === null) {
            return false;
        }
        $obrigatorios = [$loja->getRazaoSocial(), $loja->getDocumento(), $loja->getCep(), $loja->getLogradouro(), $loja->getNumero(),
            $loja->getBairro(), $loja->getCidade(), $loja->getUf(), $loja->getEmailContato(), $loja->getTelefoneContato()];
        foreach ($obrigatorios as $valor) {
            if ($valor === null || trim((string) $valor) === "") {
                return false;
            }
        }
        return true;
    }

    /**
     * Numa transação com o pedido travado: confere o pedido de novo e grava a etiqueta nova (situação gerando) ou reserva a
     * retomada da que parou. Nunca duas ativas por pedido. Devolve um ACAO_*.
     */
    private function gravarEtiqueta($pedido, $validate) {
        if (!Conexao::iniciarTransacao()) {
            return self::ACAO_ERRO;
        }
        $resultado = self::ACAO_ERRO;
        try {
            $persistenciaPedido = new PersistenciaPedido();
            $travado = $persistenciaPedido->bloquear($pedido->getId());
            if ($travado !== null) {
                $resultado = $this->reservarEtiqueta($travado, $validate);
            }
            if ($resultado === self::ACAO_OK) {
                if (Conexao::confirmarTransacao()) {
                    return self::ACAO_OK;
                }
                $resultado = self::ACAO_ERRO;
            }
        } catch (Throwable $ex) {
            Log::erro("Erro ao gravar a etiqueta do pedido " . (int) $pedido->getId(), $ex);
            $resultado = self::ACAO_ERRO;
        }
        Conexao::desfazerTransacao();
        return $resultado;
    }

    /**
     * Reserva a geração da etiqueta (grava a entrega ou retoma a parada) com o pedido travado; devolve um ACAO_*.
     */
    private function reservarEtiqueta($pedido, $validate) {
        if ($pedido->isRetirada() || !$pedido->isAcaoPermitida(ModelPedido::ACAO_POSTAR)) {
            $validate->addError("acao", self::MENSAGEM_PEDIDO_ETIQUETA);
            return self::ACAO_RECUSADA;
        }
        $persistencia = new PersistenciaEntrega();
        $atual = $persistencia->getAtual($pedido->getId());
        if ($atual === null && $persistencia->isErro()) {
            return self::ACAO_ERRO;
        }
        if ($atual !== null && $atual->isAtiva()) {
            if ($atual->isEmAndamento()) {
                $validate->addError("acao", self::MENSAGEM_ANDAMENTO);
                return self::ACAO_RECUSADA;
            }
            if (!$atual->isRetomavel()) {
                $validate->addError("acao", self::MENSAGEM_JA_TEM);
                return self::ACAO_RECUSADA;
            }
            $linhas = $persistencia->retomar($atual, $this->getSituacaoDoPasso($atual->getPasso()));
            if ($linhas === null) {
                return self::ACAO_ERRO;
            }
            if ($linhas !== 1) {
                return self::ACAO_MUDOU;
            }
            return self::ACAO_OK;
        }
        $entrega = new ModelEntrega();
        $entrega->setIdPedido((int) $pedido->getId());
        $entrega->setIdUsuario($this->getIdUsuarioLogado());
        $entrega->setServico((int) $this->servico);
        $entrega->setTransportadora(mb_substr($pedido->getTransportadora() . self::SEPARADOR_SERVICO . $pedido->getServico(), 0, ModelEntrega::TAMANHO_TRANSPORTADORA));
        if ($persistencia->insere($entrega) === null) {
            return self::ACAO_ERRO;
        }
        return self::ACAO_OK;
    }

    /**
     * Passo concluído => situação em que o fluxo continua (gravada → gerando, no carrinho → comprar, paga → gerar).
     */
    private function getSituacaoDoPasso($passo) {
        if ((int) $passo === ModelEntrega::PASSO_CARRINHO) {
            return ModelEntrega::SITUACAO_CARRINHO;
        }
        if ((int) $passo === ModelEntrega::PASSO_PAGA) {
            return ModelEntrega::SITUACAO_PAGA;
        }
        return ModelEntrega::SITUACAO_GERANDO;
    }

    /**
     * Depois do commit: carrinho, compra e geração a partir da situação gravada; com id lá, confere antes o passo (compra não se repete).
     * Falha num passo grava a falha com o passo concluído e devolve false.
     */
    private function executarFluxo($entrega, $pedido) {
        $melhorEnvio = new MelhorEnvio();
        $noProvedor = null;
        if ($entrega->getExterno() !== null) {
            $noProvedor = $this->lerSituacaoProvedor($melhorEnvio, $entrega);
        }
        if ($noProvedor === ModelEntrega::SITUACAO_CANCELADA) {
            $this->gravarCancelamento($entrega, false, null);
            $this->mensagemFluxo = self::MENSAGEM_CANCELADA_PROVEDOR;
            $this->statusFluxo = HttpStatus::UNPROCESSABLE_ENTITY;
            return false;
        }

        if ((int) $entrega->getSituacao() === ModelEntrega::SITUACAO_GERANDO) {
            $novo = $melhorEnvio->inserirCarrinho($entrega, $pedido, $this->loja, $this->produtos);
            if ($novo === null || !$this->transicionar($entrega, $novo)) {
                return $this->falhar($entrega);
            }
            $entrega = $novo;
        }

        if ((int) $entrega->getSituacao() === ModelEntrega::SITUACAO_CARRINHO) {
            $novo = null;
            if ($noProvedor === null || $noProvedor < ModelEntrega::SITUACAO_PAGA) {
                $novo = $melhorEnvio->comprar($entrega);
            }
            if ($novo === null && $this->isNoProvedor($melhorEnvio, $entrega, $noProvedor, ModelEntrega::SITUACAO_PAGA)) {
                $novo = clone $entrega;
                $novo->setSituacao(ModelEntrega::SITUACAO_PAGA)->setPasso(ModelEntrega::PASSO_PAGA);
            }
            if ($novo === null || !$this->gravarCompra($entrega, $novo)) {
                return $this->falhar($entrega);
            }
            $entrega = $novo;
        }

        if ((int) $entrega->getSituacao() === ModelEntrega::SITUACAO_PAGA) {
            $novo = null;
            if ($noProvedor === null || $noProvedor < ModelEntrega::SITUACAO_GERADA) {
                $novo = $melhorEnvio->gerar($entrega);
            }
            if ($novo === null && $this->isNoProvedor($melhorEnvio, $entrega, $noProvedor, ModelEntrega::SITUACAO_GERADA)) {
                $novo = clone $entrega;
                $novo->setSituacao(ModelEntrega::SITUACAO_GERADA)->setPasso(ModelEntrega::PASSO_GERADA);
            }
            if ($novo === null || !$this->gravarGeracao($entrega, $novo)) {
                return $this->falhar($entrega);
            }
        }
        return true;
    }

    /**
     * Situação da etiqueta lida agora no Melhor Envio (SITUACAO_*), ou null se não deu para ler.
     */
    private function lerSituacaoProvedor($melhorEnvio, $entrega) {
        $lida = $melhorEnvio->rastrear($entrega);
        if ($lida === null) {
            return null;
        }
        return $lida->getSituacaoProvedor();
    }

    /**
     * O passo falhou na chamada, mas pode ter acontecido lá (resposta perdida): já estava no provedor ou o rastreio diz agora.
     */
    private function isNoProvedor($melhorEnvio, $entrega, $noProvedor, $situacao) {
        if ($noProvedor !== null && $noProvedor !== ModelEntrega::SITUACAO_CANCELADA && $noProvedor >= $situacao) {
            return true;
        }
        $agora = $this->lerSituacaoProvedor($melhorEnvio, $entrega);
        return $agora !== null && $agora !== ModelEntrega::SITUACAO_CANCELADA && $agora >= $situacao;
    }

    /**
     * Muda a situação da entrega só se ainda for a lida (UPDATE condicional); true se mudou.
     */
    private function transicionar($atual, $novo) {
        $persistencia = new PersistenciaEntrega();
        return $persistencia->transicionar($atual, $novo) === 1;
    }

    /**
     * Grava a falha (o passo concluído continua o mesmo) e guarda a mensagem do passo; devolve false.
     */
    private function falhar($entrega) {
        $novo = clone $entrega;
        $novo->setSituacao(ModelEntrega::SITUACAO_FALHA);
        $this->transicionar($entrega, $novo);
        $this->mensagemFluxo = $novo->getMensagemFalha();
        $this->statusFluxo = HttpStatus::SERVICE_UNAVAILABLE;
        return false;
    }

    /**
     * Etiqueta paga: a situação e a auditoria (entrega.gerar: pedido, serviço e custo) na mesma transação.
     */
    private function gravarCompra($atual, $novo) {
        return $this->emTransacao(function () use ($atual, $novo) {
            return $this->transicionar($atual, $novo)
                && $this->auditar(ModelAuditoria::ENTREGA_GERAR, ModelAuditoria::ENTIDADE_ENTREGA, (int) $atual->getId(), null, $novo->getRecorteAuditoria());
        });
    }

    /**
     * Etiqueta gerada: a situação e a linha do tempo do pedido (autor: quem pediu) na mesma transação, com o pedido travado.
     */
    private function gravarGeracao($atual, $novo) {
        $idUsuario = $this->getIdUsuarioLogado();
        return $this->emTransacao(function () use ($atual, $novo, $idUsuario) {
            $persistenciaPedido = new PersistenciaPedido();
            $pedido = $persistenciaPedido->bloquear($atual->getIdPedido());
            if ($pedido === null || !$this->transicionar($atual, $novo)) {
                return false;
            }
            $persistenciaHistorico = new PersistenciaHistorico();
            return $persistenciaHistorico->registrar($pedido->getId(), $pedido->getSituacao(), self::DESCRICAO_GERADA . " (" . $novo->getTransportadora() . ")", $idUsuario);
        });
    }

    /**
     * Cancela a etiqueta aqui (o Melhor Envio já cancelou, ou ela nem chegou a ser paga), com a linha do tempo e, se foi paga,
     * a auditoria entrega.cancelar (autor: o admin; null = Sistema). Pedido travado. false se mudou ou deu erro.
     */
    private function gravarCancelamento($entrega, $paga, $idUsuario) {
        return $this->emTransacao(function () use ($entrega, $paga, $idUsuario) {
            $persistenciaPedido = new PersistenciaPedido();
            $pedido = $persistenciaPedido->bloquear($entrega->getIdPedido());
            $novo = clone $entrega;
            $novo->setSituacao(ModelEntrega::SITUACAO_CANCELADA);
            if ($pedido === null || !$this->transicionar($entrega, $novo)) {
                return false;
            }
            $persistenciaHistorico = new PersistenciaHistorico();
            if (!$persistenciaHistorico->registrar($pedido->getId(), $pedido->getSituacao(), self::DESCRICAO_CANCELADA, $idUsuario)) {
                return false;
            }
            if (!$paga) {
                return true;
            }
            return $this->auditar(ModelAuditoria::ENTREGA_CANCELAR, ModelAuditoria::ENTIDADE_ENTREGA, (int) $entrega->getId(), $entrega->getRecorteAuditoria(), $novo->getRecorteAuditoria());
        });
    }

    /**
     * Aplica o que o Melhor Envio diz da etiqueta (consulta ou webhook) numa transação: eventos novos, código e situação só para a frente.
     * Com a etiqueta ativa, postado e entregue aplicam as transições do pedido (autor Sistema); idempotente; false se deu erro.
     */
    private function aplicarConsulta($entrega, $lida) {
        for ($tentativa = 1; $tentativa <= self::TENTATIVAS; $tentativa++) {
            $anteriores = $this->notificacoes;
            $ok = $this->emTransacao(function () use ($entrega, $lida) {
                return $this->gravarConsulta($entrega, $lida);
            });
            if ($ok) {
                return true;
            }
            $this->notificacoes = $anteriores;
            if (!Conexao::isDeadlock()) {
                return false;
            }
        }
        return false;
    }

    /**
     * Grava no pedido travado os eventos e as transições do rastreio lido; false se deu erro.
     */
    private function gravarConsulta($entrega, $lida) {
        $persistenciaPedido = new PersistenciaPedido();
        $pedido = $persistenciaPedido->bloquear($entrega->getIdPedido());
        if ($pedido === null || $persistenciaPedido->carregarItens([$pedido]) === null) {
            return false;
        }
        $persistencia = new PersistenciaEntrega();
        $atual = $persistencia->getById($entrega->getId());
        if ($atual === null) {
            return false;
        }
        $persistenciaRastreio = new PersistenciaRastreio();
        if ($persistenciaRastreio->registrar($atual->getId(), $lida->getOcorridos()) === null) {
            return false;
        }

        $novo = clone $atual;
        $mudou = false;
        if ($lida->getRastreio() !== null && $lida->getRastreio() !== $atual->getRastreio()) {
            $novo->setRastreio($lida->getRastreio());
            $mudou = true;
        }
        $situacao = $lida->getSituacaoProvedor();
        if (!$atual->isFinal() && $situacao === ModelEntrega::SITUACAO_CANCELADA && !$atual->isSituacao([ModelEntrega::SITUACAO_POSTADA])) {
            $novo->setSituacao(ModelEntrega::SITUACAO_CANCELADA);
            $mudou = true;
        } else if (!$atual->isFinal() && ($situacao === ModelEntrega::SITUACAO_POSTADA || $situacao === ModelEntrega::SITUACAO_ENTREGUE)
            && $situacao > $atual->getOrdem() && $atual->getExterno() !== null) {
            $novo->setSituacao($situacao)->setPasso(ModelEntrega::PASSO_GERADA);
            $mudou = true;
        }
        if ($mudou && $persistencia->transicionar($atual, $novo) !== 1) {
            return false;
        }
        if (!$novo->isAtiva() || $pedido->isRetirada()) {
            return true;
        }
        return $this->aplicarPedido($pedido, $novo, $lida);
    }

    /**
     * Postada (ou entregue) no Melhor Envio: o pedido ainda não postado passa por postar com o código de rastreio (e-mail de
     * envio); entregue: o postado passa por entregar (entregue_em = a data do Melhor Envio). Já postado à mão: não refaz.
     */
    private function aplicarPedido($pedido, $entrega, $lida) {
        $situacao = (int) $entrega->getSituacao();
        if ($situacao !== ModelEntrega::SITUACAO_POSTADA && $situacao !== ModelEntrega::SITUACAO_ENTREGUE) {
            return true;
        }
        if ($pedido->isAcaoPermitida(ModelPedido::ACAO_POSTAR) && $entrega->getRastreio() !== null) {
            $entrada = new ModelPedido();
            $entrada->setRastreio($entrega->getRastreio());
            if ($this->postarPedido($pedido, $entrada, null, new Validate()) !== self::ACAO_OK) {
                return false;
            }
            $persistenciaPedido = new PersistenciaPedido();
            $pedido = $persistenciaPedido->bloquear($pedido->getId());
            if ($pedido === null || $persistenciaPedido->carregarItens([$pedido]) === null) {
                return false;
            }
        }
        if ($situacao !== ModelEntrega::SITUACAO_ENTREGUE || !$pedido->isAcaoPermitida(ModelPedido::ACAO_ENTREGAR)) {
            return true;
        }
        $novo = clone $pedido;
        $novo->setEnvioSituacao(ModelPedido::ENVIO_ENTREGUE)->setSituacao(ModelPedido::SITUACAO_CONCLUIDO)
            ->setEntregueEm($this->getDataEntrega($lida));
        return $this->mudar($pedido, $novo, self::DESCRICAO_ENTREGUE, null, null) === self::ACAO_OK;
    }

    /**
     * Data da entrega vinda do Melhor Envio (nunca no futuro); sem ela, agora.
     */
    private function getDataEntrega($lida) {
        $agora = DateUtils::currentDateTime();
        foreach ($lida->getOcorridos() as $ocorrido) {
            if ($ocorrido->getSituacao() === "delivered" && $ocorrido->getOcorridoEm() <= $agora) {
                return $ocorrido->getOcorridoEm();
            }
        }
        return $agora;
    }

}
