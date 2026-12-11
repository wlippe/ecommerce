<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\Dinheiro;

/**
 * Cobrança do PIX automático ou do cartão (E25) no provedor (Mercado Pago). Gravada na transação do pedido (situação CRIANDO, com a chave de
 * idempotência e o valor); a chamada ao provedor é feita depois do commit e a situação muda só por UPDATE condicional
 * (PersistenciaPagamento::transicionar). pedidoSituacao (não é coluna) é a situação atual do pedido, para a tela parar de
 * consultar quando ele sai do aguardando. Cartão: parcelas preenchidas (isCartao), com bandeira, final do cartão e o motivo da
 * recusa; o token de uso único do Brick e o documento do pagador só passam em memória (não são colunas, nunca saem no JSON) e
 * são apagados depois da chamada ao provedor. situacaoProvedor (não é coluna) é a situação lida agora no provedor (já traduzida
 * para SITUACAO_*, null se ainda não decidida ou não confere com a cobrança); painel muda o JSON para o detalhe do painel.
 * Estorno (E26, só na cobrança aprovada): estorno_situacao e as datas mudam só por PersistenciaPagamento::transicionarEstorno;
 * estornoProvedor (não é coluna) é o estorno lido agora no provedor (ESTORNO_ESTORNADO, ESTORNO_PARCIAL ou, na resposta do
 * pedido de estorno, ESTORNO_SOLICITADO).
 * @author Walter Felipe Bachmann
 * @since 29/11/2026
 */
class ModelPagamento implements JsonSerializable {

    const PROVEDOR_MERCADO_PAGO = 1;
    const SITUACAO_CRIANDO = 1;
    const SITUACAO_AGUARDANDO = 2;
    const SITUACAO_APROVADO = 3;
    const SITUACAO_RECUSADO = 4;
    const SITUACAO_EXPIRADO = 5;
    const SITUACAO_FALHA = 6;
    const SITUACOES = [
        self::SITUACAO_CRIANDO => "Gerando o PIX",
        self::SITUACAO_AGUARDANDO => "Aguardando o pagamento",
        self::SITUACAO_APROVADO => "Pagamento aprovado",
        self::SITUACAO_RECUSADO => "Cancelado",
        self::SITUACAO_EXPIRADO => "Expirado",
        self::SITUACAO_FALHA => "Não foi possível gerar o PIX"
    ];
    // Textos da cobrança de cartão (mesmas situações).
    const SITUACOES_CARTAO = [
        self::SITUACAO_CRIANDO => "Processando o pagamento",
        self::SITUACAO_AGUARDANDO => "Em análise",
        self::SITUACAO_APROVADO => "Pagamento aprovado",
        self::SITUACAO_RECUSADO => "Recusado",
        self::SITUACAO_EXPIRADO => "Expirado",
        self::SITUACAO_FALHA => "Aguardando a confirmação do Mercado Pago"
    ];
    // Motivo da recusa do cartão (status_detail do provedor) => texto para o cliente; sem nenhum dado do cartão.
    const MOTIVOS = [
        "bad_filled_card_data" => "Confira os dados do cartão e tente de novo.",
        "invalid_card_token" => "Os dados do cartão expiraram. Preencha de novo e tente outra vez.",
        "high_risk" => "O pagamento foi recusado pela análise de segurança. Use outro cartão ou outra forma de pagamento.",
        "rejected_by_issuer" => "O banco emissor recusou o pagamento. Use outro cartão ou fale com o seu banco.",
        "required_call_for_authorize" => "O banco emissor pede que você autorize o pagamento. Ligue para o banco e tente de novo.",
        "max_attempts_exceeded" => "Você atingiu o limite de tentativas com este cartão. Use outro cartão.",
        "card_disabled" => "O cartão está bloqueado ou inativo. Fale com o seu banco ou use outro cartão.",
        "insufficient_amount" => "O cartão não tem limite ou saldo suficiente. Use outro cartão.",
        "card_insufficient_amount" => "O cartão não tem limite ou saldo suficiente. Use outro cartão.",
        "amount_limit_exceeded" => "O valor passou do limite permitido para este cartão. Use outro cartão.",
        "invalid_installments" => "O cartão não aceita esse número de parcelas. Escolha outro.",
        "processing_error" => "Não foi possível processar o pagamento. Tente de novo em instantes.",
        "3ds_challenge_expired" => "O tempo para confirmar o pagamento no banco terminou. Tente de novo.",
        "expired" => "O prazo do pagamento terminou.",
        "valor_divergente" => "O valor do pedido mudou. Confira o total e pague de novo."
    ];
    const MOTIVO_PADRAO = "O pagamento não foi aprovado. Confira os dados ou use outro cartão.";
    const TIPO_CREDITO = "credit_card";
    const TIPO_DEBITO = "debit_card";
    const TAMANHO_MOTIVO = 40;
    // Ainda pode virar um PIX pago: nunca existem dois destes por pedido.
    const SITUACOES_ATIVAS = [self::SITUACAO_CRIANDO, self::SITUACAO_AGUARDANDO, self::SITUACAO_FALHA];
    // Encerrada aqui (recusada/cancelada ou expirada): só uma order aprovada lá ainda a leva a aprovado (pagamento atrasado).
    const SITUACOES_ENCERRADAS = [self::SITUACAO_RECUSADO, self::SITUACAO_EXPIRADO];
    const TAMANHO_EXTERNO = 64;
    // Conciliação sem tarefa agendada: intervalo mínimo entre consultas ao provedor (tela do cliente e botão do painel).
    const SEGUNDOS_CONSULTA = 30;
    const SEGUNDOS_CONSULTA_PAINEL = 10;
    // Estorno pelo Mercado Pago (E26): solicitando (gravado antes da chamada), solicitado (o provedor aceitou e falta a
    // confirmação), estornado (confirmado), falha (a chamada falhou) e parcial (visto no provedor; o parcial é da E45).
    const ESTORNO_SOLICITANDO = 1;
    const ESTORNO_SOLICITADO = 2;
    const ESTORNO_ESTORNADO = 3;
    const ESTORNO_FALHA = 4;
    const ESTORNO_PARCIAL = 5;
    const ESTORNOS = [
        self::ESTORNO_SOLICITANDO => "Pedindo o estorno ao Mercado Pago",
        self::ESTORNO_SOLICITADO => "Estorno solicitado ao Mercado Pago",
        self::ESTORNO_ESTORNADO => "Estornado pelo Mercado Pago",
        self::ESTORNO_FALHA => "Falha ao pedir o estorno",
        self::ESTORNO_PARCIAL => "Estorno parcial no Mercado Pago"
    ];

    private $id;
    private $idPedido;
    private $provedor = self::PROVEDOR_MERCADO_PAGO;
    private $externo;
    private $idempotencia;
    private $situacao = self::SITUACAO_CRIANDO;
    private $valor = "0.00";
    private $copiaCola;
    private $bandeira;
    private $parcelas;
    private $finalCartao;
    private $motivo;
    private $expiraEm;
    private $consultadoEm;
    private $estornoSituacao;
    private $estornoSolicitadoEm;
    private $estornadoEm;
    private $criadoEm;
    private $atualizadoEm;
    // Não é coluna: nome do comprador do pedido (JOIN da lista do histórico, só leitura).
    private $comprador;

    // Não é coluna: situação atual do pedido (expirado quando o prazo passou), só para o JSON.
    private $pedidoSituacao = null;
    // Não é coluna: situação no provedor lida pela consulta ou pelo webhook (SITUACAO_*), só para a conciliação.
    private $situacaoProvedor = null;
    // Não é coluna: estorno lido no provedor (ESTORNO_*), só para a conciliação e a resposta do pedido de estorno.
    private $estornoProvedor = null;
    // Não é coluna: formato do detalhe do painel (sem copia e cola, com o id no provedor mascarado).
    private $painel = false;
    // Não é coluna: formato da linha do histórico de transações do painel (E24).
    private $lista = false;

    // Não são colunas, só em memória até a chamada ao provedor (cartão): o token de uso único do Brick, o tipo (crédito ou
    // débito) e o documento do pagador. Nunca gravados, nunca no Log nem no JSON.
    private $token = null;
    private $tipoCartao = null;
    private $documentoTipo = null;
    private $documento = null;

    /** Retorna o id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Retorna o id do pedido. */
    public function getIdPedido() {
        return $this->idPedido;
    }

    /** Define o id do pedido. */
    public function setIdPedido($idPedido) {
        $this->idPedido = $idPedido;
        return $this;
    }

    /** Retorna o provedor (PROVEDOR_*). */
    public function getProvedor() {
        return $this->provedor;
    }

    /** Define o provedor (PROVEDOR_*). */
    public function setProvedor($provedor) {
        $this->provedor = $provedor;
        return $this;
    }

    /** Retorna o id do registro no provedor. */
    public function getExterno() {
        return $this->externo;
    }

    /** Define o id do registro no provedor. */
    public function setExterno($externo) {
        $this->externo = $externo;
        return $this;
    }

    /** Retorna a chave de idempotência (UUID) da cobrança. */
    public function getIdempotencia() {
        return $this->idempotencia;
    }

    /** Define a chave de idempotência (UUID) da cobrança. */
    public function setIdempotencia($idempotencia) {
        $this->idempotencia = $idempotencia;
        return $this;
    }

    /** Retorna a situação. */
    public function getSituacao() {
        return $this->situacao;
    }

    /** Define a situação. */
    public function setSituacao($situacao) {
        $this->situacao = $situacao;
        return $this;
    }

    /** Retorna o valor. */
    public function getValor() {
        return $this->valor;
    }

    /** Define o valor. */
    public function setValor($valor) {
        $this->valor = $valor;
        return $this;
    }

    /** Retorna o código PIX copia e cola. */
    public function getCopiaCola() {
        return $this->copiaCola;
    }

    /** Define o código PIX copia e cola. */
    public function setCopiaCola($copiaCola) {
        $this->copiaCola = $copiaCola;
        return $this;
    }

    /** Retorna a bandeira do cartão (id do Brick). */
    public function getBandeira() {
        return $this->bandeira;
    }

    /** Define a bandeira do cartão (id do Brick). */
    public function setBandeira($bandeira) {
        $this->bandeira = $bandeira;
        return $this;
    }

    /** Retorna a quantidade de parcelas do cartão. */
    public function getParcelas() {
        return $this->parcelas;
    }

    /** Define a quantidade de parcelas do cartão. */
    public function setParcelas($parcelas) {
        $this->parcelas = $parcelas;
        return $this;
    }

    /** Retorna os 4 últimos dígitos do cartão. */
    public function getFinalCartao() {
        return $this->finalCartao;
    }

    /** Define os 4 últimos dígitos do cartão. */
    public function setFinalCartao($finalCartao) {
        $this->finalCartao = $finalCartao;
        return $this;
    }

    /** Retorna o motivo (status_detail) da recusa. */
    public function getMotivo() {
        return $this->motivo;
    }

    /** Define o motivo (status_detail) da recusa. */
    public function setMotivo($motivo) {
        $this->motivo = $motivo;
        return $this;
    }

    /** Retorna o token do cartão (só em memória). */
    public function getToken() {
        return $this->token;
    }

    /** Define o token do cartão (só em memória). */
    public function setToken($token) {
        $this->token = $token;
        return $this;
    }

    /** Retorna o tipo do cartão (crédito ou débito). */
    public function getTipoCartao() {
        return $this->tipoCartao;
    }

    /** Define o tipo do cartão (crédito ou débito). */
    public function setTipoCartao($tipoCartao) {
        $this->tipoCartao = $tipoCartao;
        return $this;
    }

    /** Retorna o tipo do documento do pagador (CPF ou CNPJ). */
    public function getDocumentoTipo() {
        return $this->documentoTipo;
    }

    /** Define o tipo do documento do pagador (CPF ou CNPJ). */
    public function setDocumentoTipo($documentoTipo) {
        $this->documentoTipo = $documentoTipo;
        return $this;
    }

    /** Retorna o CPF ou CNPJ (só dígitos). */
    public function getDocumento() {
        return $this->documento;
    }

    /** Define o CPF ou CNPJ (só dígitos). */
    public function setDocumento($documento) {
        $this->documento = $documento;
        return $this;
    }

    /**
     * Apaga da memória o token e o documento do pagador (depois da chamada ao provedor).
     */
    public function limparDadosCartao() {
        $this->token = null;
        $this->documentoTipo = null;
        $this->documento = null;
        return $this;
    }

    /** Indica se a cobrança é de cartão (só ela tem parcelas). */
    public function isCartao() {
        return $this->parcelas !== null;
    }

    /** Indica se a cobrança foi recusada. */
    public function isRecusado() {
        return (int) $this->situacao === self::SITUACAO_RECUSADO;
    }

    /**
     * Texto da recusa do cartão para o cliente (pelo motivo do provedor); null fora da recusa.
     */
    public function getMensagemRecusa() {
        if (!$this->isCartao() || !$this->isRecusado()) {
            return null;
        }
        if ($this->motivo !== null && isset(self::MOTIVOS[$this->motivo])) {
            return self::MOTIVOS[$this->motivo];
        }
        return self::MOTIVO_PADRAO;
    }

    /**
     * Motivo aceito para gravar (código curto do provedor, ex.: "insufficient_amount"), ou null.
     */
    public static function normalizarMotivo($motivo) {
        if (!is_string($motivo)) {
            return null;
        }
        $motivo = strtolower(trim($motivo));
        if (preg_match("/^[a-z0-9_]{1," . self::TAMANHO_MOTIVO . "}$/", $motivo) !== 1) {
            return null;
        }
        return $motivo;
    }

    /**
     * Bandeira (payment_method_id do Brick: "visa", "master", "elo"...) aceita para gravar.
     */
    public static function isBandeiraValida($bandeira) {
        return is_string($bandeira) && preg_match("/^[a-z0-9_]{1,20}$/", $bandeira) === 1;
    }

    /** Retorna a data e hora de expiração. */
    public function getExpiraEm() {
        return $this->expiraEm;
    }

    /** Define a data e hora de expiração. */
    public function setExpiraEm($expiraEm) {
        $this->expiraEm = $expiraEm;
        return $this;
    }

    /** Retorna a data e hora da última consulta ao provedor. */
    public function getConsultadoEm() {
        return $this->consultadoEm;
    }

    /** Define a data e hora da última consulta ao provedor. */
    public function setConsultadoEm($consultadoEm) {
        $this->consultadoEm = $consultadoEm;
        return $this;
    }

    /** Retorna a situação do estorno (ESTORNO_*). */
    public function getEstornoSituacao() {
        return $this->estornoSituacao;
    }

    /** Define a situação do estorno (ESTORNO_*). */
    public function setEstornoSituacao($estornoSituacao) {
        $this->estornoSituacao = $estornoSituacao;
        return $this;
    }

    /** Retorna a data e hora do pedido de estorno. */
    public function getEstornoSolicitadoEm() {
        return $this->estornoSolicitadoEm;
    }

    /** Define a data e hora do pedido de estorno. */
    public function setEstornoSolicitadoEm($estornoSolicitadoEm) {
        $this->estornoSolicitadoEm = $estornoSolicitadoEm;
        return $this;
    }

    /** Retorna a data e hora da confirmação do estorno. */
    public function getEstornadoEm() {
        return $this->estornadoEm;
    }

    /** Define a data e hora da confirmação do estorno. */
    public function setEstornadoEm($estornadoEm) {
        $this->estornadoEm = $estornadoEm;
        return $this;
    }

    /** Retorna o estorno lido na order do provedor. */
    public function getEstornoProvedor() {
        return $this->estornoProvedor;
    }

    /** Define o estorno lido na order do provedor. */
    public function setEstornoProvedor($estornoProvedor) {
        $this->estornoProvedor = $estornoProvedor;
        return $this;
    }

    /** Retorna a data e hora de criação (AAAA-MM-DD HH:MM:SS). */
    public function getCriadoEm() {
        return $this->criadoEm;
    }

    /** Define a data e hora de criação (AAAA-MM-DD HH:MM:SS). */
    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    /** Retorna a data e hora da última alteração (AAAA-MM-DD HH:MM:SS). */
    public function getAtualizadoEm() {
        return $this->atualizadoEm;
    }

    /** Define a data e hora da última alteração (AAAA-MM-DD HH:MM:SS). */
    public function setAtualizadoEm($atualizadoEm) {
        $this->atualizadoEm = $atualizadoEm;
        return $this;
    }

    /** Retorna a situação do pedido da cobrança. */
    public function getPedidoSituacao() {
        return $this->pedidoSituacao;
    }

    /** Define a situação do pedido da cobrança. */
    public function setPedidoSituacao($pedidoSituacao) {
        $this->pedidoSituacao = $pedidoSituacao;
        return $this;
    }

    /** Retorna a situação lida no provedor. */
    public function getSituacaoProvedor() {
        return $this->situacaoProvedor;
    }

    /** Define a situação lida no provedor. */
    public function setSituacaoProvedor($situacaoProvedor) {
        $this->situacaoProvedor = $situacaoProvedor;
        return $this;
    }

    /** Indica se o JSON sai no formato do painel. */
    public function isPainel() {
        return $this->painel;
    }

    /** Define se o JSON sai no formato do painel. */
    public function setPainel($painel) {
        $this->painel = $painel;
        return $this;
    }

    /**
     * Minutos de validade no provedor: expira_em menos criado_em (estável entre tentativas); fora de 30 min a 24 h, o padrão do PIX (30).
     */
    public function getMinutosValidade() {
        $criado = strtotime((string) $this->criadoEm);
        $expira = strtotime((string) $this->expiraEm);
        if ($criado === false || $expira === false) {
            return ModelRecebimento::EXPIRACAO_PIX_AUTOMATICO;
        }
        $minutos = (int) round(($expira - $criado) / 60);
        if ($minutos < ModelRecebimento::EXPIRACAO_MINIMA || $minutos > ModelRecebimento::EXPIRACAO_MAXIMA_PIX_AUTOMATICO) {
            return ModelRecebimento::EXPIRACAO_PIX_AUTOMATICO;
        }
        return $minutos;
    }

    /** Retorna o nome de quem comprou. */
    public function getComprador() {
        return $this->comprador;
    }

    /** Define o nome de quem comprou. */
    public function setComprador($comprador) {
        $this->comprador = $comprador;
        return $this;
    }

    /** Indica se o JSON sai no formato da lista. */
    public function isLista() {
        return $this->lista;
    }

    /** Define se o JSON sai no formato da lista. */
    public function setLista($lista) {
        $this->lista = $lista;
        return $this;
    }

    /** Valor da cobrança em centavos inteiros. */
    public function getValorCentavos() {
        return Dinheiro::paraCentavos($this->valor);
    }

    /** Indica se a cobrança aguarda o pagamento. */
    public function isAguardando() {
        return (int) $this->situacao === self::SITUACAO_AGUARDANDO;
    }

    /**
     * A criação no provedor falhou ou ficou pela metade: "Gerar PIX novamente" pode repetir com a mesma idempotência.
     */
    public function isRegeravel() {
        if ($this->isCartao()) {
            return false;
        }
        return (int) $this->situacao === self::SITUACAO_CRIANDO || (int) $this->situacao === self::SITUACAO_FALHA;
    }

    /** Indica se a cobrança ainda está em curso (nunca há duas por pedido). */
    public function isAtiva() {
        return in_array((int) $this->situacao, self::SITUACOES_ATIVAS, true);
    }

    /** Indica se a cobrança terminou sem pagamento (recusada ou expirada). */
    public function isEncerrada() {
        return in_array((int) $this->situacao, self::SITUACOES_ENCERRADAS, true);
    }

    /** Indica se a cobrança foi aprovada. */
    public function isAprovado() {
        return (int) $this->situacao === self::SITUACAO_APROVADO;
    }

    /**
     * Dá para conferir no provedor: cobrança ainda ativa, ou com um estorno em aberto (E26), e com a order já criada lá.
     */
    public function isConsultavel() {
        return ($this->isAtiva() || $this->isEstornoAberto()) && self::isExternoValido($this->externo);
    }

    /** Indica se a situação do estorno está entre as informadas. */
    private function isEstorno($situacoes) {
        return $this->estornoSituacao !== null && in_array((int) $this->estornoSituacao, $situacoes, true);
    }

    /**
     * O estorno dá para pedir pela API: cobrança aprovada e com a order no provedor (PIX automático ou cartão).
     */
    public function isEstornavel() {
        return $this->isAprovado() && self::isExternoValido($this->externo);
    }

    /**
     * Estorno pedido e ainda sem confirmação (solicitando, solicitado ou com falha na chamada): a consulta ainda muda algo.
     */
    public function isEstornoAberto() {
        return $this->isEstorno([self::ESTORNO_SOLICITANDO, self::ESTORNO_SOLICITADO, self::ESTORNO_FALHA]);
    }

    /**
     * O provedor já aceitou o pedido de estorno: só falta a confirmação (pedir de novo não muda nada).
     */
    public function isEstornoSolicitado() {
        return $this->isEstorno([self::ESTORNO_SOLICITADO]);
    }

    /** Indica se o estorno já foi confirmado. */
    public function isEstornado() {
        return $this->isEstorno([self::ESTORNO_ESTORNADO]);
    }

    /** Texto da situação do estorno, ou null se não há estorno. */
    public function getEstornoDescricao() {
        if ($this->estornoSituacao !== null && isset(self::ESTORNOS[(int) $this->estornoSituacao])) {
            return self::ESTORNOS[(int) $this->estornoSituacao];
        }
        return null;
    }

    /** Texto da situação da cobrança (no cartão, com os textos próprios). */
    public function getSituacaoDescricao() {
        if ($this->isCartao() && isset(self::SITUACOES_CARTAO[(int) $this->situacao])) {
            return self::SITUACOES_CARTAO[(int) $this->situacao];
        }
        if (isset(self::SITUACOES[(int) $this->situacao])) {
            return self::SITUACOES[(int) $this->situacao];
        }
        return null;
    }

    /**
     * Chave de idempotência nova (UUID v4) enviada ao provedor; a mesma chave nunca cria duas cobranças lá.
     */
    public static function gerarIdempotencia() {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        return substr($hex, 0, 8) . "-" . substr($hex, 8, 4) . "-" . substr($hex, 12, 4) . "-" . substr($hex, 16, 4) . "-" . substr($hex, 20, 12);
    }

    /**
     * Id da order no provedor aceito para gravar: texto curto só com letras, números, hífen e sublinhado.
     */
    public static function isExternoValido($externo) {
        return is_string($externo) && preg_match("/^[A-Za-z0-9_-]{1," . self::TAMANHO_EXTERNO . "}$/", $externo) === 1;
    }

    /**
     * Formato da API (só o dono do pedido): situação, o copia e cola (só aguardando), valor e prazo. O id no provedor e a
     * chave de idempotência não saem.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        if ($this->lista) {
            return $this->getJsonLista();
        }
        if ($this->painel) {
            return $this->getJsonPainel();
        }
        $copiaCola = null;
        if ($this->isAguardando()) {
            $copiaCola = $this->copiaCola;
        }
        $pedidoSituacao = null;
        if ($this->pedidoSituacao !== null) {
            $pedidoSituacao = (int) $this->pedidoSituacao;
        }
        $json = [
            "idPedido" => (int) $this->idPedido,
            "situacao" => (int) $this->situacao,
            "situacaoDescricao" => $this->getSituacaoDescricao(),
            "regeravel" => $this->isRegeravel(),
            "copiaCola" => $copiaCola,
            "valor" => Dinheiro::paraDecimal($this->getValorCentavos()),
            "expiraEm" => $this->expiraEm,
            "pedidoSituacao" => $pedidoSituacao,
            "cartao" => $this->isCartao()
        ];
        return $json + $this->getJsonCartao();
    }

    /**
     * Cartão: bandeira, final (4 dígitos), parcelas e o texto da recusa (sem o código do provedor); vazio no PIX.
     */
    private function getJsonCartao() {
        if (!$this->isCartao()) {
            return [];
        }
        return [
            "bandeira" => $this->bandeira,
            "final" => $this->finalCartao,
            "parcelas" => (int) $this->parcelas,
            "mensagem" => $this->getMensagemRecusa()
        ];
    }

    /**
     * Linha do histórico de transações do painel: pedido, comprador (nome), valor, situação e datas. O id da order sai só com
     * os 4 últimos caracteres; a idempotência e o copia e cola nunca saem.
     */
    private function getJsonLista() {
        return [
            "id" => (int) $this->id,
            "idPedido" => (int) $this->idPedido,
            "comprador" => $this->comprador,
            "valor" => Dinheiro::paraDecimal($this->getValorCentavos()),
            "situacao" => (int) $this->situacao,
            "situacaoDescricao" => $this->getSituacaoDescricao(),
            "externo" => ModelAuditoria::mascarar($this->externo),
            "cartao" => $this->isCartao(),
            "criadoEm" => $this->criadoEm,
            "atualizadoEm" => $this->atualizadoEm
        ];
    }

    /**
     * Detalhe do pedido no painel: situação, valor, prazo e a última consulta ao provedor. O id da order sai só com os 4
     * últimos caracteres; a idempotência e o copia e cola não saem.
     */
    private function getJsonPainel() {
        return [
            "situacao" => (int) $this->situacao,
            "situacaoDescricao" => $this->getSituacaoDescricao(),
            "valor" => Dinheiro::paraDecimal($this->getValorCentavos()),
            "expiraEm" => $this->expiraEm,
            "consultadoEm" => $this->consultadoEm,
            "criadoEm" => $this->criadoEm,
            "atualizadoEm" => $this->atualizadoEm,
            "externo" => ModelAuditoria::mascarar($this->externo),
            "consultavel" => $this->isConsultavel(),
            "cartao" => $this->isCartao(),
            "motivo" => $this->motivo
        ] + $this->getJsonEstorno() + $this->getJsonCartao();
    }

    /**
     * Estorno no detalhe do painel (E26): se dá para estornar pela API, a situação do estorno e as datas.
     */
    private function getJsonEstorno() {
        $situacao = null;
        if ($this->estornoSituacao !== null) {
            $situacao = (int) $this->estornoSituacao;
        }
        return [
            "estornavel" => $this->isEstornavel(),
            "estornoSituacao" => $situacao,
            "estornoDescricao" => $this->getEstornoDescricao(),
            "estornoSolicitadoEm" => $this->estornoSolicitadoEm,
            "estornadoEm" => $this->estornadoEm
        ];
    }

}
