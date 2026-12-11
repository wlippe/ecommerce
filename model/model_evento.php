<?php

namespace Model;

/**
 * Notificação (webhook) recebida de um provedor (Mercado Pago ou, desde a E29, Melhor Envio), gravada só depois de a assinatura conferir. externo é o id da
 * notificação (único por provedor): a repetida não é reprocessada depois de processada ou ignorada; com erro, a próxima
 * entrega reprocessa. A situação e as tentativas mudam só por UPDATE condicional da persistência. Não sai pela API.
 * @author Walter Felipe Bachmann
 * @since 29/11/2026
 */
class ModelEvento {

    const PROVEDOR_MERCADO_PAGO = 1;
    // E29: rastreio das etiquetas (externo = hash do corpo assinado, recurso = id da etiqueta).
    const PROVEDOR_MELHOR_ENVIO = 2;
    const SITUACAO_RECEBIDO = 0;
    const SITUACAO_PROCESSADO = 1;
    const SITUACAO_IGNORADO = 2;
    const SITUACAO_ERRO = 3;
    const TAMANHO_EXTERNO = 100;
    const TAMANHO_TIPO = 60;
    const TAMANHO_RECURSO = 64;

    private $id;
    private $provedor = self::PROVEDOR_MERCADO_PAGO;
    private $externo;
    private $tipo;
    private $recurso;
    private $idPagamento;
    private $situacao = self::SITUACAO_RECEBIDO;
    private $tentativas = 1;
    private $criadoEm;
    private $processadoEm;

    /** Retorna o id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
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

    /** Retorna o tipo. */
    public function getTipo() {
        return $this->tipo;
    }

    /** Define o tipo. */
    public function setTipo($tipo) {
        $this->tipo = $tipo;
        return $this;
    }

    /** Retorna o id do recurso no provedor. */
    public function getRecurso() {
        return $this->recurso;
    }

    /** Define o id do recurso no provedor. */
    public function setRecurso($recurso) {
        $this->recurso = $recurso;
        return $this;
    }

    /** Retorna o id da cobrança relacionada. */
    public function getIdPagamento() {
        return $this->idPagamento;
    }

    /** Define o id da cobrança relacionada. */
    public function setIdPagamento($idPagamento) {
        $this->idPagamento = $idPagamento;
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

    /** Retorna a data e hora de criação (AAAA-MM-DD HH:MM:SS). */
    public function getCriadoEm() {
        return $this->criadoEm;
    }

    /** Define a data e hora de criação (AAAA-MM-DD HH:MM:SS). */
    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    /** Retorna a data e hora do fim do processamento. */
    public function getProcessadoEm() {
        return $this->processadoEm;
    }

    /** Define a data e hora do fim do processamento. */
    public function setProcessadoEm($processadoEm) {
        $this->processadoEm = $processadoEm;
        return $this;
    }

    /**
     * Já tratada (processada ou ignorada): a repetição responde 200 sem reprocessar.
     */
    public function isConcluido() {
        return (int) $this->situacao === self::SITUACAO_PROCESSADO || (int) $this->situacao === self::SITUACAO_IGNORADO;
    }

    /**
     * Texto aceito como identificador do provedor (id da notificação, ação, id da order): só letras, números, ponto, dois
     * pontos, hífen e sublinhado, até $tamanho caracteres.
     */
    public static function isIdentificadorValido($texto, $tamanho) {
        return is_string($texto) && preg_match("/^[A-Za-z0-9_.:-]{1," . (int) $tamanho . "}$/", $texto) === 1;
    }

}
