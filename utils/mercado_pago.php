<?php

namespace Utils;

use JsonSerializable;
use Model\ModelPagamento;
use ReturnTypeWillChange;
use stdClass;

/**
 * PIX automático pela API de Orders do Mercado Pago (POST /v1/orders e GET /v1/orders/{id}), sem SDK, com o Access Token do
 * config.php (MERCADO_PAGO_ACCESS_TOKEN). Cada criação leva a chave de idempotência da própria cobrança (X-Idempotency-Key):
 * repetir a chamada (timeout, "Gerar PIX novamente") devolve a mesma order, nunca uma segunda. O Log recebe só o host, o
 * status HTTP e o código de erro da API: nunca o token, o e-mail do pagador, o CPF nem o copia e cola.
 * Também é o JSON do aviso do painel ({configurado, sandbox}), sem nenhuma credencial. Confere a assinatura das notificações
 * (webhook, MERCADO_PAGO_WEBHOOK_SEGREDO) e cancela a order do pedido expirado ou cancelado (POST /v1/orders/{id}/cancel).
 * Cartão (E25, criarCartao): a order leva o token de uso único gerado pelo Card Payment Brick no navegador (o número do cartão
 * nunca passa por aqui); o token e o documento do pagador só vão no corpo da chamada, nunca no Log nem no retorno.
 * Estorno (E26, estornar): POST /v1/orders/{id}/refund, total sem corpo ou parcial com a transação e o valor (pronto para a
 * E45), com a idempotência derivada da cobrança (repetir nunca pede dois estornos); a consulta lê o estorno da order.
 * @author Walter Felipe Bachmann
 * @since 29/11/2026
 */
class MercadoPago implements JsonSerializable {

    const URL_ORDERS = "https://api.mercadopago.com/v1/orders";
    // Prazo do PIX no provedor: ISO 8601 "PT<minutos>M" com a expiração do meio de pagamento (mínimo do Mercado Pago: 30 min).
    const VALIDADE_PIX_FORMATO = "PT%dM";
    const SEGUNDOS_CONEXAO = 3;
    const SEGUNDOS_TOTAL = 8;
    // Consulta da tela do cliente e cancelamento depois da resposta: não podem prender a requisição.
    const SEGUNDOS_CONEXAO_RAPIDA = 2;
    const SEGUNDOS_TOTAL_RAPIDA = 3;
    // Situações da order (GET /v1/orders/{id}): "processed" é o PIX pago; "canceled"/"failed" encerram (com status_detail
    // "expired" quando o prazo venceu). As outras (created, processing, action_required, refunded...) não mudam a situação da
    // cobrança (o estorno é lido à parte, em getEstornoProvedor).
    const STATUS_PAGO = "processed";
    const STATUS_ENCERRADOS = ["canceled", "failed", "expired"];
    const DETALHE_EXPIRADO = "expired";
    // Estorno da order: "refunded" (total) e "partially_refunded" (parcial) no status ou no status_detail da order ou do
    // pagamento; 409 de pedido repetido (já estornada ou estorno total em andamento) conta como pedido feito.
    const ESTORNO_TOTAL = "refunded";
    const ESTORNO_PARCIAL = "partially_refunded";
    const ERRO_JA_ESTORNADA = "order_already_refunded";
    const ERRO_ESTORNO_EM_ANDAMENTO = "order_refund_already_in_process";
    // Cartão: HTTP 402 = a order foi criada, mas o pagamento falhou (recusa); 400/422 com código = dados recusados pelo provedor.
    const HTTP_PAGAMENTO_RECUSADO = 402;
    const HTTP_RECUSADOS = [400, 402, 422];
    const DOCUMENTOS_PAGADOR = ["CPF", "CNPJ"];
    const TAMANHO_TOKEN = 200;
    const TAMANHO_CODIGO_LOG = 60;
    const TAMANHO_COPIA_COLA = 1000;

    private $erro = false;

    /**
     * A última getReferencia falhou por motivo técnico (rede, timeout, 5xx, sem credencial), e não por a order não ser da loja:
     * o webhook responde 503 para o provedor tentar de novo.
     */
    public function isErro() {
        return $this->erro;
    }

    /**
     * Há Access Token no config.php (configs antigos, sem a constante, ficam sem o PIX automático).
     */
    public static function isConfigurado() {
        return self::getToken() !== "";
    }

    /**
     * Cartão (Card Payment Brick): precisa do Access Token (servidor) e da Public Key (escrita na view do checkout).
     */
    public static function isCartaoConfigurado() {
        return self::isConfigurado() && self::getChavePublica() !== "";
    }

    /**
     * Public Key do config.php (MERCADO_PAGO_PUBLIC_KEY), a única credencial que pode ir para o navegador; "" se ausente.
     */
    public static function getChavePublica() {
        if (!defined("MERCADO_PAGO_PUBLIC_KEY")) {
            return "";
        }
        $chave = constant("MERCADO_PAGO_PUBLIC_KEY");
        if (!is_string($chave)) {
            return "";
        }
        return trim($chave);
    }

    /**
     * Token do Brick com formato aceito para enviar ao provedor (texto curto, só letras, números e hífen).
     */
    public static function isTokenCartaoValido($token) {
        return is_string($token) && preg_match("/^[A-Za-z0-9-]{8," . self::TAMANHO_TOKEN . "}$/", $token) === 1;
    }

    /**
     * Ambiente informado no config.php (só para o aviso do painel; quem decide é a própria credencial). Ausente vale true.
     */
    public static function isSandbox() {
        if (!defined("MERCADO_PAGO_SANDBOX")) {
            return true;
        }
        return constant("MERCADO_PAGO_SANDBOX") !== false;
    }

    /**
     * Cria a order do PIX da cobrança ($pagamento, ModelPagamento com idempotência, valor e pedido) para o e-mail do
     * comprador. Devolve uma cópia da cobrança com o id da order e, se já veio, o copia e cola; null se falhou (motivo no Log).
     */
    public function criarPix($pagamento, $email) {
        if (!self::isConfigurado()) {
            return null;
        }
        $valor = Dinheiro::paraTexto($pagamento->getValorCentavos());
        $cliente = $this->novoCliente();
        // Formato do JSON da API de Orders: vai direto para o Json::encode.
        $cliente->postJson(self::URL_ORDERS, [
            "type" => "online",
            "processing_mode" => "automatic",
            "total_amount" => $valor,
            "external_reference" => (string) (int) $pagamento->getIdPedido(),
            "payer" => ["email" => (string) $email],
            "transactions" => [
                "payments" => [[
                    "amount" => $valor,
                    "payment_method" => ["id" => "pix", "type" => "bank_transfer"],
                    "expiration_time" => sprintf(self::VALIDADE_PIX_FORMATO, $pagamento->getMinutosValidade())
                ]]
            ]
        ], [
            "Authorization: Bearer " . self::getToken(),
            "X-Idempotency-Key: " . $pagamento->getIdempotencia()
        ]);
        return $this->lerResposta($cliente, $pagamento, "criar o PIX");
    }

    /**
     * Cria a order do cartão da cobrança ($pagamento com idempotência, valor, pedido, bandeira, parcelas e, só em memória, o
     * token, o tipo e o documento do pagador). Devolve uma cópia sem os dados do cartão, com o id da order (se veio),
     * a situação já decidida em getSituacaoProvedor (APROVADO, RECUSADO com o motivo, ou AGUARDANDO em análise) e null se a
     * chamada falhou sem resposta conclusiva (rede, timeout, 5xx, credencial): a cobrança fica para o webhook ou o painel.
     */
    public function criarCartao($pagamento, $email) {
        if (!self::isConfigurado() || !self::isTokenCartaoValido($pagamento->getToken())) {
            return null;
        }
        $valor = Dinheiro::paraTexto($pagamento->getValorCentavos());
        $tipo = ModelPagamento::TIPO_CREDITO;
        if ($pagamento->getTipoCartao() === ModelPagamento::TIPO_DEBITO) {
            $tipo = ModelPagamento::TIPO_DEBITO;
        }
        $pagador = ["email" => (string) $email];
        if (in_array($pagamento->getDocumentoTipo(), self::DOCUMENTOS_PAGADOR, true) && is_string($pagamento->getDocumento())) {
            $pagador["identification"] = ["type" => $pagamento->getDocumentoTipo(), "number" => $pagamento->getDocumento()];
        }
        $meio = [
            "id" => (string) $pagamento->getBandeira(),
            "type" => $tipo,
            "token" => $pagamento->getToken(),
            "installments" => (int) $pagamento->getParcelas()
        ];
        $cliente = $this->novoCliente();
        // Formato do JSON da API de Orders: vai direto para o Json::encode.
        $cliente->postJson(self::URL_ORDERS, [
            "type" => "online",
            "processing_mode" => "automatic",
            "total_amount" => $valor,
            "external_reference" => (string) (int) $pagamento->getIdPedido(),
            "payer" => $pagador,
            "transactions" => ["payments" => [["amount" => $valor, "payment_method" => $meio]]]
        ], [
            "Authorization: Bearer " . self::getToken(),
            "X-Idempotency-Key: " . $pagamento->getIdempotencia()
        ]);
        unset($meio, $pagador);
        $novo = clone $pagamento;
        $novo->limparDadosCartao();
        return $this->lerRespostaCartao($cliente, $novo);
    }

    /**
     * Resposta da criação do cartão: 2xx ou 402 com a order (status lido como na consulta; ainda sem decisão = em análise);
     * 400/402/422 sem order = recusado com o código da API. Outros status ou falha de transporte = null (motivo no Log).
     */
    private function lerRespostaCartao($cliente, $novo) {
        if ($cliente->isErro()) {
            return null;
        }
        $corpo = $cliente->getCorpo();
        $status = $cliente->getStatus();
        if (!$cliente->isSucesso() && !in_array($status, self::HTTP_RECUSADOS, true)) {
            Log::erro("Mercado Pago recusou criar o pagamento com cartão (HTTP " . $status . "): " . $this->getCodigoErro($corpo));
            return null;
        }
        if (is_object($corpo) && isset($corpo->id) && ModelPagamento::isExternoValido($corpo->id)) {
            $novo->setExterno($corpo->id);
            $situacao = $this->getSituacaoProvedor($corpo, $novo);
            if ($situacao === null && $status === self::HTTP_PAGAMENTO_RECUSADO) {
                $situacao = ModelPagamento::SITUACAO_RECUSADO;
            }
            if ($situacao === null) {
                $situacao = ModelPagamento::SITUACAO_AGUARDANDO;
            }
            $novo->setSituacaoProvedor($situacao);
            if ($situacao === ModelPagamento::SITUACAO_RECUSADO || $situacao === ModelPagamento::SITUACAO_EXPIRADO) {
                $novo->setMotivo($this->getMotivo($corpo));
            }
            return $novo;
        }
        if ($cliente->isSucesso()) {
            Log::erro("Mercado Pago devolveu a order do cartão fora do formato esperado (HTTP " . $status . ").");
            return null;
        }
        Log::erro("Mercado Pago recusou o pagamento com cartão (HTTP " . $status . "): " . $this->getCodigoErro($corpo));
        $novo->setSituacaoProvedor(ModelPagamento::SITUACAO_RECUSADO);
        $novo->setMotivo(ModelPagamento::normalizarMotivo($this->getCodigoErro($corpo)));
        return $novo;
    }

    /**
     * Motivo da recusa: o status_detail do primeiro pagamento da order (ou o da order, ou o código de erro), já normalizado.
     */
    public function getMotivo($corpo) {
        $detalhe = null;
        if (is_object($corpo) && isset($corpo->transactions) && is_object($corpo->transactions) && isset($corpo->transactions->payments)
            && is_array($corpo->transactions->payments) && !empty($corpo->transactions->payments)
            && is_object($corpo->transactions->payments[0]) && isset($corpo->transactions->payments[0]->status_detail)) {
            $detalhe = $corpo->transactions->payments[0]->status_detail;
        }
        if (!is_string($detalhe) && is_object($corpo) && isset($corpo->status_detail)) {
            $detalhe = $corpo->status_detail;
        }
        if (!is_string($detalhe)) {
            $detalhe = $this->getCodigoErro($corpo);
        }
        return ModelPagamento::normalizarMotivo($detalhe);
    }

    /**
     * Webhook de uma order que a loja não tem gravada (a resposta da criação se perdeu): o id do pedido dela
     * (external_reference), para conferir se é a cobrança do pedido. null se não deu para ler (confira isErro).
     */
    public function getReferencia($externo) {
        $this->erro = false;
        if (!ModelPagamento::isExternoValido($externo)) {
            return null;
        }
        if (!self::isConfigurado()) {
            $this->erro = true;
            return null;
        }
        $cliente = $this->novoCliente();
        $cliente->getJson(self::URL_ORDERS . "/" . rawurlencode($externo), ["Authorization: Bearer " . self::getToken()]);
        if ($cliente->isErro()) {
            $this->erro = true;
            return null;
        }
        if (!$cliente->isSucesso()) {
            // 404 = a order não existe nesta conta (não é nossa); outro status (401, 429, 5xx) é falha para tentar de novo.
            if ($cliente->getStatus() !== HttpStatus::NOT_FOUND) {
                $this->erro = true;
                Log::erro("Mercado Pago recusou ler a order do webhook (HTTP " . $cliente->getStatus() . "): " . $this->getCodigoErro($cliente->getCorpo()));
            }
            return null;
        }
        $corpo = $cliente->getCorpo();
        if (!is_object($corpo) || !isset($corpo->external_reference)) {
            return null;
        }
        $referencia = (string) $corpo->external_reference;
        if (preg_match("/^[1-9][0-9]{0,9}$/", $referencia) !== 1) {
            return null;
        }
        return (int) $referencia;
    }

    /**
     * Relê a order já criada (id no provedor gravado na cobrança): quando a criação respondeu sem o copia e cola e na
     * conciliação (webhook, painel, tela do cliente; rapida = timeout curto). Mesma resposta de criarPix, com a situação no
     * provedor (getSituacaoProvedor) já conferida contra o pedido e o valor da cobrança.
     */
    public function consultar($pagamento, $rapida = false) {
        if (!self::isConfigurado() || !ModelPagamento::isExternoValido($pagamento->getExterno())) {
            return null;
        }
        $cliente = $this->novoCliente();
        if ($rapida) {
            $cliente->setTempoLimite(self::SEGUNDOS_CONEXAO_RAPIDA, self::SEGUNDOS_TOTAL_RAPIDA);
        }
        $cliente->getJson(self::URL_ORDERS . "/" . rawurlencode($pagamento->getExterno()), [
            "Authorization: Bearer " . self::getToken()
        ]);
        return $this->lerResposta($cliente, $pagamento, "consultar o PIX");
    }

    /**
     * Cancela a order da cobrança no provedor (pedido expirado ou cancelado; chamado depois do commit). A chave de
     * idempotência é derivada da cobrança, então repetir não cancela duas vezes; order já encerrada lá conta como feita.
     * true se cancelou; a falha só vai para o Log.
     */
    public function cancelar($pagamento) {
        if (!self::isConfigurado() || !ModelPagamento::isExternoValido($pagamento->getExterno())) {
            return false;
        }
        $cliente = $this->novoCliente();
        $cliente->setTempoLimite(self::SEGUNDOS_CONEXAO_RAPIDA, self::SEGUNDOS_TOTAL_RAPIDA);
        $cliente->postJson(self::URL_ORDERS . "/" . rawurlencode($pagamento->getExterno()) . "/cancel", new stdClass(), [
            "Authorization: Bearer " . self::getToken(),
            "X-Idempotency-Key: " . self::getIdempotenciaCancelamento($pagamento)
        ]);
        if ($cliente->isErro()) {
            return false;
        }
        if ($cliente->isSucesso()) {
            return true;
        }
        $codigo = $this->getCodigoErro($cliente->getCorpo());
        if ($codigo === "order_already_canceled" || $codigo === "cannot_cancel_order") {
            return true;
        }
        Log::erro("Mercado Pago recusou cancelar o PIX (HTTP " . $cliente->getStatus() . "): " . $codigo);
        return false;
    }

    /**
     * Pede o estorno da order da cobrança aprovada (depois do commit): total sem corpo ou, com $centavos, parcial na transação
     * do pagamento (lida da order; E45). A chave de idempotência é derivada da cobrança, do valor e, no parcial, da referência de
     * quem pede (a devolução: "devolucao-<id>"), então repetir o mesmo pedido (timeout, "Tentar estorno novamente") nunca estorna
     * duas vezes e dois parciais de mesmo valor de devoluções diferentes não colidem. Devolve uma cópia da cobrança com getEstornoProvedor() = ESTORNADO
     * ou PARCIAL (a order já voltou estornada) ou SOLICITADO (aceito, falta a confirmação); null se falhou (motivo no Log).
     */
    public function estornar($pagamento, $centavos = null, $referencia = null) {
        if (!self::isConfigurado() || !ModelPagamento::isExternoValido($pagamento->getExterno())) {
            return null;
        }
        $url = self::URL_ORDERS . "/" . rawurlencode($pagamento->getExterno()) . "/refund";
        $cabecalhos = [
            "Authorization: Bearer " . self::getToken(),
            "X-Idempotency-Key: " . self::getIdempotenciaEstorno($pagamento, $centavos, $referencia)
        ];
        $cliente = $this->novoCliente();
        if ($centavos === null) {
            $cliente->postSemCorpo($url, $cabecalhos);
        } else {
            $transacao = $this->getTransacao($pagamento);
            if ($transacao === null || (int) $centavos < 1 || (int) $centavos > $pagamento->getValorCentavos()) {
                return null;
            }
            // Formato do JSON da API de Orders: vai direto para o Json::encode.
            $cliente->postJson($url, ["transactions" => [["id" => $transacao, "amount" => Dinheiro::paraTexto((int) $centavos)]]], $cabecalhos);
        }
        if ($cliente->isErro()) {
            return null;
        }
        $corpo = $cliente->getCorpo();
        $novo = clone $pagamento;
        if ($cliente->isSucesso()) {
            $estorno = null;
            if (is_object($corpo)) {
                $estorno = $this->getEstornoProvedor($corpo, $pagamento);
            }
            if ($estorno === null) {
                $estorno = ModelPagamento::ESTORNO_SOLICITADO;
            }
            return $novo->setEstornoProvedor($estorno);
        }
        $codigo = $this->getCodigoErro($corpo);
        if ($codigo === self::ERRO_ESTORNO_EM_ANDAMENTO) {
            return $novo->setEstornoProvedor(ModelPagamento::ESTORNO_SOLICITADO);
        }
        if ($codigo === self::ERRO_JA_ESTORNADA) {
            $consultada = $this->consultar($pagamento);
            if ($consultada !== null && $consultada->getEstornoProvedor() !== null) {
                return $novo->setEstornoProvedor($consultada->getEstornoProvedor());
            }
            return $novo->setEstornoProvedor(ModelPagamento::ESTORNO_SOLICITADO);
        }
        Log::erro("Mercado Pago recusou o estorno (HTTP " . $cliente->getStatus() . "): " . $codigo);
        return null;
    }

    /**
     * Id da transação (pagamento) da order para o estorno parcial: o do primeiro pagamento da order relida no provedor; null se
     * não deu para ler.
     */
    private function getTransacao($pagamento) {
        $cliente = $this->novoCliente();
        $cliente->getJson(self::URL_ORDERS . "/" . rawurlencode($pagamento->getExterno()), ["Authorization: Bearer " . self::getToken()]);
        if ($cliente->isErro() || !$cliente->isSucesso()) {
            return null;
        }
        $primeiro = $this->getPrimeiroPagamento($cliente->getCorpo());
        if ($primeiro === null || !isset($primeiro->id) || !ModelPagamento::isExternoValido($primeiro->id)) {
            return null;
        }
        return $primeiro->id;
    }

    /**
     * Webhook configurado: há a assinatura secreta no config.php.
     */
    public static function isWebhookConfigurado() {
        return self::getSegredoWebhook() !== "";
    }

    /**
     * Confere o cabeçalho x-signature ("ts=...,v1=...") da notificação: HMAC-SHA256 com o segredo do webhook sobre o
     * manifesto "id:<data.id>;request-id:<x-request-id>;ts:<ts>;" (data.id da query string, em minúsculas se alfanumérico;
     * as partes ausentes saem do manifesto, como manda a documentação). Comparação em tempo constante.
     */
    public static function isAssinaturaValida($assinatura, $idRequisicao, $idRecurso) {
        $segredo = self::getSegredoWebhook();
        if ($segredo === "" || !is_string($assinatura) || $assinatura === "" || strlen($assinatura) > 300) {
            return false;
        }
        $ts = null;
        $v1 = null;
        foreach (explode(",", $assinatura) as $parte) {
            $par = explode("=", trim($parte), 2);
            if (count($par) !== 2) {
                continue;
            }
            if (trim($par[0]) === "ts") {
                $ts = trim($par[1]);
            } else if (trim($par[0]) === "v1") {
                $v1 = strtolower(trim($par[1]));
            }
        }
        if ($ts === null || $v1 === null || preg_match("/^[0-9]{1,20}$/", $ts) !== 1 || preg_match("/^[0-9a-f]{64}$/", $v1) !== 1) {
            return false;
        }
        $manifesto = "";
        if (is_string($idRecurso) && $idRecurso !== "") {
            $id = $idRecurso;
            if (preg_match("/^[A-Za-z0-9]+$/", $id) === 1) {
                $id = strtolower($id);
            }
            $manifesto .= "id:" . $id . ";";
        }
        if (is_string($idRequisicao) && $idRequisicao !== "") {
            $manifesto .= "request-id:" . $idRequisicao . ";";
        }
        $manifesto .= "ts:" . $ts . ";";
        return hash_equals(hash_hmac("sha256", $manifesto, $segredo), $v1);
    }

    /**
     * Chave do cancelamento (UUID derivado da idempotência da cobrança): sempre a mesma para a mesma cobrança e diferente da
     * chave da criação.
     */
    private static function getIdempotenciaCancelamento($pagamento) {
        $hex = hash("sha256", "cancelar:" . $pagamento->getIdempotencia());
        return substr($hex, 0, 8) . "-" . substr($hex, 8, 4) . "-" . substr($hex, 12, 4) . "-" . substr($hex, 16, 4) . "-" . substr($hex, 20, 12);
    }

    /**
     * Chave do estorno (UUID derivado da idempotência da cobrança, do valor ("total" ou os centavos do parcial) e da referência do
     * parcial): sempre a mesma para o mesmo pedido de estorno e diferente das chaves da criação e do cancelamento. Sem referência
     * a chave é a mesma de antes (o total não muda).
     */
    private static function getIdempotenciaEstorno($pagamento, $centavos, $referencia = null) {
        $valor = "total";
        if ($centavos !== null) {
            $valor = (string) (int) $centavos;
            if ($referencia !== null) {
                $valor .= ":" . $referencia;
            }
        }
        $hex = hash("sha256", "estornar:" . $valor . ":" . $pagamento->getIdempotencia());
        return substr($hex, 0, 8) . "-" . substr($hex, 8, 4) . "-" . substr($hex, 12, 4) . "-" . substr($hex, 16, 4) . "-" . substr($hex, 20, 12);
    }

    /**
     * Estorno lido na order (ModelPagamento::ESTORNO_ESTORNADO ou ESTORNO_PARCIAL), pelo status ou status_detail da order ou do
     * primeiro pagamento; null se não há estorno ou se a order não é do pedido da cobrança (vai para o Log).
     */
    private function getEstornoProvedor($corpo, $pagamento) {
        $primeiro = $this->getPrimeiroPagamento($corpo);
        $order = [$this->getTextoMinusculo($corpo, "status"), $this->getTextoMinusculo($corpo, "status_detail")];
        $transacao = [$this->getTextoMinusculo($primeiro, "status"), $this->getTextoMinusculo($primeiro, "status_detail")];
        $estorno = null;
        if (in_array(self::ESTORNO_PARCIAL, $order, true) || in_array(self::ESTORNO_PARCIAL, $transacao, true)) {
            $estorno = ModelPagamento::ESTORNO_PARCIAL;
        }
        if (in_array(self::ESTORNO_TOTAL, $order, true) || ($estorno === null && in_array(self::ESTORNO_TOTAL, $transacao, true))) {
            $estorno = ModelPagamento::ESTORNO_ESTORNADO;
        }
        if ($estorno === null) {
            return null;
        }
        $referencia = null;
        if (isset($corpo->external_reference) && (is_string($corpo->external_reference) || is_int($corpo->external_reference))) {
            $referencia = (string) $corpo->external_reference;
        }
        if ($referencia !== (string) (int) $pagamento->getIdPedido()) {
            Log::erro("Mercado Pago: a order estornada não é do pedido " . (int) $pagamento->getIdPedido() . "; ignorada.");
            return null;
        }
        return $estorno;
    }

    /** Lê um campo texto do objeto em minúsculas, ou vazio se ausente. */
    private function getTextoMinusculo($objeto, $campo) {
        if (!is_object($objeto) || !isset($objeto->$campo) || !is_string($objeto->$campo)) {
            return null;
        }
        return strtolower($objeto->$campo);
    }

    /**
     * O primeiro pagamento (transação) da order, ou null.
     */
    private function getPrimeiroPagamento($corpo) {
        if (!is_object($corpo) || !isset($corpo->transactions) || !is_object($corpo->transactions)
            || !isset($corpo->transactions->payments) || !is_array($corpo->transactions->payments)
            || empty($corpo->transactions->payments) || !is_object($corpo->transactions->payments[0])) {
            return null;
        }
        return $corpo->transactions->payments[0];
    }

    /** Cliente HTTP com o timeout curto das chamadas ao provedor. */
    private function novoCliente() {
        $cliente = new HttpCliente();
        $cliente->setTempoLimite(self::SEGUNDOS_CONEXAO, self::SEGUNDOS_TOTAL);
        return $cliente;
    }

    /**
     * Lê id da order e o qr_code do primeiro pagamento. Order criada sem o copia e cola (criação assíncrona) volta só com o
     * id, para a próxima tentativa consultar em vez de criar.
     */
    private function lerResposta($cliente, $pagamento, $operacao) {
        if ($cliente->isErro()) {
            return null;
        }
        $corpo = $cliente->getCorpo();
        if (!$cliente->isSucesso()) {
            Log::erro("Mercado Pago recusou " . $operacao . " (HTTP " . $cliente->getStatus() . "): " . $this->getCodigoErro($corpo));
            return null;
        }
        if (!is_object($corpo) || !isset($corpo->id) || !ModelPagamento::isExternoValido($corpo->id)) {
            Log::erro("Mercado Pago devolveu a order fora do formato esperado ao " . $operacao . " (HTTP " . $cliente->getStatus() . ").");
            return null;
        }
        $novo = clone $pagamento;
        $novo->setExterno($corpo->id);
        $novo->setCopiaCola($this->getCopiaCola($corpo));
        $novo->setSituacaoProvedor($this->getSituacaoProvedor($corpo, $pagamento));
        $novo->setEstornoProvedor($this->getEstornoProvedor($corpo, $pagamento));
        if ($pagamento->isCartao()) {
            $novo->setCopiaCola(null);
            if ($novo->getSituacaoProvedor() === ModelPagamento::SITUACAO_RECUSADO) {
                $novo->setMotivo($this->getMotivo($corpo));
            }
        }
        return $novo;
    }

    /**
     * Traduz a situação da order para a da cobrança (SITUACAO_APROVADO, RECUSADO ou EXPIRADO), ou null se ainda não decidiu.
     * Nunca confia só na situação: a order precisa ser do pedido (external_reference) e, paga, do valor da cobrança; se não
     * confere, vai para o Log e devolve null (nada muda).
     */
    private function getSituacaoProvedor($corpo, $pagamento) {
        $status = null;
        if (isset($corpo->status) && is_string($corpo->status)) {
            $status = strtolower($corpo->status);
        }
        if ($status !== self::STATUS_PAGO && !in_array($status, self::STATUS_ENCERRADOS, true)) {
            return null;
        }
        $referencia = null;
        if (isset($corpo->external_reference) && (is_string($corpo->external_reference) || is_int($corpo->external_reference))) {
            $referencia = (string) $corpo->external_reference;
        }
        if ($referencia !== (string) (int) $pagamento->getIdPedido()) {
            Log::erro("Mercado Pago: a order consultada não é do pedido " . (int) $pagamento->getIdPedido() . "; ignorada.");
            return null;
        }
        if ($status !== self::STATUS_PAGO) {
            $detalhe = null;
            if (isset($corpo->status_detail) && is_string($corpo->status_detail)) {
                $detalhe = strtolower($corpo->status_detail);
            }
            if ($status === self::DETALHE_EXPIRADO || $detalhe === self::DETALHE_EXPIRADO) {
                return ModelPagamento::SITUACAO_EXPIRADO;
            }
            return ModelPagamento::SITUACAO_RECUSADO;
        }
        $valor = $pagamento->getValorCentavos();
        $total = $this->getCentavos($corpo, "total_amount");
        $pago = $this->getCentavos($corpo, "total_paid_amount");
        if ($total !== $valor || (isset($corpo->total_paid_amount) && $pago !== $valor)) {
            Log::erro("Mercado Pago: o valor da order paga não confere com a cobrança do pedido " . (int) $pagamento->getIdPedido() . "; deixada para o painel.");
            return null;
        }
        return ModelPagamento::SITUACAO_APROVADO;
    }

    /**
     * Valor em reais da order ("50.00", 50 ou 50.5) em centavos; null se ausente ou inválido.
     */
    private function getCentavos($corpo, $campo) {
        if (!isset($corpo->$campo)) {
            return null;
        }
        $valor = $corpo->$campo;
        if (is_float($valor)) {
            $valor = number_format($valor, 2, ".", "");
        }
        return Dinheiro::paraCentavos($valor);
    }

    /** Lê o código copia e cola do primeiro pagamento da order, ou null. */
    private function getCopiaCola($corpo) {
        if (!isset($corpo->transactions) || !is_object($corpo->transactions) || !isset($corpo->transactions->payments)
            || !is_array($corpo->transactions->payments) || empty($corpo->transactions->payments)) {
            return null;
        }
        $pagamento = $corpo->transactions->payments[0];
        if (!is_object($pagamento) || !isset($pagamento->payment_method) || !is_object($pagamento->payment_method)) {
            return null;
        }
        $codigo = null;
        if (isset($pagamento->payment_method->qr_code)) {
            $codigo = $pagamento->payment_method->qr_code;
        }
        if (!is_string($codigo) || $codigo === "" || strlen($codigo) > self::TAMANHO_COPIA_COLA) {
            return null;
        }
        return $codigo;
    }

    /**
     * Só o código do erro da API (ex.: "invalid_credentials"), curto; nunca a mensagem inteira, que pode repetir dados enviados.
     */
    private function getCodigoErro($corpo) {
        $codigo = null;
        if (is_object($corpo) && isset($corpo->errors) && is_array($corpo->errors) && !empty($corpo->errors)
            && is_object($corpo->errors[0]) && isset($corpo->errors[0]->code)) {
            $codigo = $corpo->errors[0]->code;
        } else if (is_object($corpo) && isset($corpo->code)) {
            $codigo = $corpo->code;
        } else if (is_object($corpo) && isset($corpo->error)) {
            $codigo = $corpo->error;
        }
        if (!is_string($codigo) && !is_int($codigo)) {
            return "sem código";
        }
        return preg_replace("/[^A-Za-z0-9_.-]/", "", mb_substr((string) $codigo, 0, self::TAMANHO_CODIGO_LOG));
    }

    /** Access Token do config.php, ou vazio se ausente. */
    private static function getToken() {
        if (!defined("MERCADO_PAGO_ACCESS_TOKEN")) {
            return "";
        }
        $token = constant("MERCADO_PAGO_ACCESS_TOKEN");
        if (!is_string($token)) {
            return "";
        }
        return trim($token);
    }

    /** Segredo do webhook do config.php, ou vazio se ausente. */
    private static function getSegredoWebhook() {
        if (!defined("MERCADO_PAGO_WEBHOOK_SEGREDO")) {
            return "";
        }
        $segredo = constant("MERCADO_PAGO_WEBHOOK_SEGREDO");
        if (!is_string($segredo)) {
            return "";
        }
        return trim($segredo);
    }

    /**
     * Aviso do painel: {configurado, sandbox, webhook, cartao (Access Token e Public Key)}. Nenhuma credencial nem segredo sai
     * daqui.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "configurado" => self::isConfigurado(),
            "sandbox" => self::isSandbox(),
            "webhook" => self::isWebhookConfigurado(),
            "cartao" => self::isCartaoConfigurado()
        ];
    }

}
