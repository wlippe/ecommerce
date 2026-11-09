<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * E-mail de um pedido (recebido, pago, enviado, cancelado ou arrependimento: recibo e recusa da devolução) com a mensagem já
 * montada em texto puro, gravado na mesma transação do evento e enviado depois do commit. A situação e as tentativas mudam só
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
    const EVENTOS = [
        self::EVENTO_RECEBIDO => "Pedido recebido",
        self::EVENTO_PAGO => "Pagamento confirmado",
        self::EVENTO_ENVIADO => "Pedido enviado",
        self::EVENTO_CANCELADO => "Pedido cancelado",
        self::EVENTO_ARREPENDIMENTO => "Arrependimento"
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
    private $evento;
    private $email;
    private $assunto;
    private $mensagem;
    private $situacao = self::SITUACAO_PENDENTE;
    private $tentativas = 0;
    private $enviadoEm;
    private $criadoEm;

    public function getId() {
        return $this->id;
    }

    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    public function getIdPedido() {
        return $this->idPedido;
    }

    public function setIdPedido($idPedido) {
        $this->idPedido = $idPedido;
        return $this;
    }

    public function getEvento() {
        return $this->evento;
    }

    public function setEvento($evento) {
        $this->evento = $evento;
        return $this;
    }

    public function getEmail() {
        return $this->email;
    }

    public function setEmail($email) {
        $this->email = $email;
        return $this;
    }

    public function getAssunto() {
        return $this->assunto;
    }

    public function setAssunto($assunto) {
        $this->assunto = $assunto;
        return $this;
    }

    public function getMensagem() {
        return $this->mensagem;
    }

    public function setMensagem($mensagem) {
        $this->mensagem = $mensagem;
        return $this;
    }

    public function getSituacao() {
        return $this->situacao;
    }

    public function setSituacao($situacao) {
        $this->situacao = $situacao;
        return $this;
    }

    public function getTentativas() {
        return $this->tentativas;
    }

    public function setTentativas($tentativas) {
        $this->tentativas = $tentativas;
        return $this;
    }

    public function getEnviadoEm() {
        return $this->enviadoEm;
    }

    public function setEnviadoEm($enviadoEm) {
        $this->enviadoEm = $enviadoEm;
        return $this;
    }

    public function getCriadoEm() {
        return $this->criadoEm;
    }

    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    public function isEnviado() {
        return (int) $this->situacao === self::SITUACAO_ENVIADO;
    }

    /**
     * Só pendente ou com falha pode ser enviado de novo; o já enviado nunca é reenviado.
     */
    public function isReenviavel() {
        return !$this->isEnviado();
    }

    public static function isEventoValido($evento) {
        return is_int($evento) && isset(self::EVENTOS[$evento]);
    }

    public static function isSituacaoValida($situacao) {
        return is_int($situacao) && isset(self::SITUACOES[$situacao]);
    }

    public function getEventoDescricao() {
        if (isset(self::EVENTOS[(int) $this->evento])) {
            return self::EVENTOS[(int) $this->evento];
        }
        return null;
    }

    public function getSituacaoDescricao() {
        if (isset(self::SITUACOES[(int) $this->situacao])) {
            return self::SITUACOES[(int) $this->situacao];
        }
        return null;
    }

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
