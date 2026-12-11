<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * E-mail de um pedido (recebido, pago, enviado, cancelado, arrependimento: recibo e recusa da devolução, estornado pelo
 * Mercado Pago, E26, reposição de estoque, E51, carrinho abandonado ou campanha, E56, sem pedido; atendimento, E58, com o pedido do chamado ou sem) com a mensagem já montada em texto puro, gravado na mesma transação do evento e enviado depois do commit. A situação e as tentativas mudam só
 * por UPDATE condicional da persistência. A mensagem não sai pela API (só o painel vê os dados de controle).
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ModelNotificacao implements JsonSerializable {

    const EVENTO_RECEBIDO = 1;
    const EVENTO_PAGO = 2;
    const EVENTO_ENVIADO = 3;
    const EVENTO_CANCELADO = 4;
    const EVENTO_ARREPENDIMENTO = 5;
    const EVENTO_ESTORNADO = 6;
    const EVENTO_REPOSICAO = 7;
    const EVENTO_CARRINHO = 8;
    const EVENTO_CAMPANHA = 9;
    const EVENTO_ATENDIMENTO = 10;
    const EVENTOS = [
        self::EVENTO_RECEBIDO => "Pedido recebido",
        self::EVENTO_PAGO => "Pagamento confirmado",
        self::EVENTO_ENVIADO => "Pedido enviado",
        self::EVENTO_CANCELADO => "Pedido cancelado",
        self::EVENTO_ARREPENDIMENTO => "Arrependimento",
        self::EVENTO_ESTORNADO => "Valor estornado",
        self::EVENTO_REPOSICAO => "Reposição de estoque",
        self::EVENTO_CARRINHO => "Carrinho abandonado",
        self::EVENTO_CAMPANHA => "Campanha",
        self::EVENTO_ATENDIMENTO => "Atendimento"
    ];
    const SITUACAO_PENDENTE = 0;
    const SITUACAO_ENVIADO = 1;
    const SITUACAO_FALHA = 2;
    const SITUACOES = [
        self::SITUACAO_PENDENTE => "Pendente",
        self::SITUACAO_ENVIADO => "Enviado",
        self::SITUACAO_FALHA => "Falha"
    ];
    const TAMANHO_EMAIL = 150;
    const TAMANHO_ASSUNTO = 150;

    private $id;
    private $idPedido;
    private $idCampanha;
    private $evento;
    private $email;
    private $assunto;
    private $mensagem;
    private $situacao = self::SITUACAO_PENDENTE;
    private $tentativas = 0;
    private $enviadoEm;
    private $criadoEm;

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

    /** Retorna o id da campanha de e-mail. */
    public function getIdCampanha() {
        return $this->idCampanha;
    }

    /** Define o id da campanha de e-mail. */
    public function setIdCampanha($idCampanha) {
        $this->idCampanha = $idCampanha;
        return $this;
    }

    /** Retorna o evento do pedido que gerou o e-mail (EVENTO_*). */
    public function getEvento() {
        return $this->evento;
    }

    /** Define o evento do pedido que gerou o e-mail (EVENTO_*). */
    public function setEvento($evento) {
        $this->evento = $evento;
        return $this;
    }

    /** Retorna o e-mail. */
    public function getEmail() {
        return $this->email;
    }

    /** Define o e-mail. */
    public function setEmail($email) {
        $this->email = $email;
        return $this;
    }

    /** Retorna o assunto do e-mail. */
    public function getAssunto() {
        return $this->assunto;
    }

    /** Define o assunto do e-mail. */
    public function setAssunto($assunto) {
        $this->assunto = $assunto;
        return $this;
    }

    /** Retorna o texto puro do e-mail. */
    public function getMensagem() {
        return $this->mensagem;
    }

    /** Define o texto puro do e-mail. */
    public function setMensagem($mensagem) {
        $this->mensagem = $mensagem;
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

    /** Retorna a quantidade de tentativas. */
    public function getTentativas() {
        return $this->tentativas;
    }

    /** Define a quantidade de tentativas. */
    public function setTentativas($tentativas) {
        $this->tentativas = $tentativas;
        return $this;
    }

    /** Retorna a data e hora do envio. */
    public function getEnviadoEm() {
        return $this->enviadoEm;
    }

    /** Define a data e hora do envio. */
    public function setEnviadoEm($enviadoEm) {
        $this->enviadoEm = $enviadoEm;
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

    /** Indica se o e-mail já foi enviado. */
    public function isEnviado() {
        return (int) $this->situacao === self::SITUACAO_ENVIADO;
    }

    /**
     * Só pendente ou com falha pode ser enviado de novo; o já enviado nunca é reenviado.
     */
    public function isReenviavel() {
        return !$this->isEnviado();
    }

    /** Confere se o evento é um dos EVENTO_* conhecidos. */
    public static function isEventoValido($evento) {
        return is_int($evento) && isset(self::EVENTOS[$evento]);
    }

    /** Confere se a situação é uma das SITUACAO_* conhecidas. */
    public static function isSituacaoValida($situacao) {
        return is_int($situacao) && isset(self::SITUACOES[$situacao]);
    }

    /** Texto do evento, ou null se desconhecido. */
    public function getEventoDescricao() {
        if (isset(self::EVENTOS[(int) $this->evento])) {
            return self::EVENTOS[(int) $this->evento];
        }
        return null;
    }

    /** Texto da situação do envio, ou null se desconhecida. */
    public function getSituacaoDescricao() {
        if (isset(self::SITUACOES[(int) $this->situacao])) {
            return self::SITUACOES[(int) $this->situacao];
        }
        return null;
    }

    /** Formato da notificação na API; a mensagem não sai. */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "id" => (int) $this->id,
            "idPedido" => $this->idPedido,
            "evento" => (int) $this->evento,
            "eventoTexto" => $this->getEventoDescricao(),
            "email" => $this->email,
            "situacao" => (int) $this->situacao,
            "situacaoTexto" => $this->getSituacaoDescricao(),
            "tentativas" => (int) $this->tentativas,
            "enviadoEm" => $this->enviadoEm,
            "criadoEm" => $this->criadoEm
        ];
    }

}
