<?php

namespace Model;

/**
 * Movimentação de estoque de uma variação: entrada, saída ou ajuste de inventário.
 * O saldo resultante guarda a quantidade da variação logo após a movimentação.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ModelEstoqueMovimentacao {

    const TIPO_ENTRADA = 1;
    const TIPO_SAIDA = 2;
    const TIPO_AJUSTE = 3;

    private $id;
    private $idVariacao;
    private $idUsuario;
    private $tipo;
    private $quantidade;
    private $saldoResultante;
    private $referencia;
    private $observacoes;
    private $criadoEm;

    public function getId() {
        return $this->id;
    }

    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    public function getIdVariacao() {
        return $this->idVariacao;
    }

    public function setIdVariacao($idVariacao) {
        $this->idVariacao = $idVariacao;
        return $this;
    }

    public function getIdUsuario() {
        return $this->idUsuario;
    }

    public function setIdUsuario($idUsuario) {
        $this->idUsuario = $idUsuario;
        return $this;
    }

    public function getTipo() {
        return $this->tipo;
    }

    public function setTipo($tipo) {
        $this->tipo = $tipo;
        return $this;
    }

    public function getQuantidade() {
        return $this->quantidade;
    }

    public function setQuantidade($quantidade) {
        $this->quantidade = $quantidade;
        return $this;
    }

    public function getSaldoResultante() {
        return $this->saldoResultante;
    }

    public function setSaldoResultante($saldoResultante) {
        $this->saldoResultante = $saldoResultante;
        return $this;
    }

    public function getReferencia() {
        return $this->referencia;
    }

    public function setReferencia($referencia) {
        $this->referencia = $referencia;
        return $this;
    }

    public function getObservacoes() {
        return $this->observacoes;
    }

    public function setObservacoes($observacoes) {
        $this->observacoes = $observacoes;
        return $this;
    }

    public function getCriadoEm() {
        return $this->criadoEm;
    }

    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    public function isEntrada() {
        return (int) $this->tipo === self::TIPO_ENTRADA;
    }

    public function isSaida() {
        return (int) $this->tipo === self::TIPO_SAIDA;
    }

    public function isAjuste() {
        return (int) $this->tipo === self::TIPO_AJUSTE;
    }

    /**
     * Valida o tipo contra a lista fixa de tipos aceitos.
     */
    public static function isTipoValido($tipo) {
        return in_array((int) $tipo, [self::TIPO_ENTRADA, self::TIPO_SAIDA, self::TIPO_AJUSTE], true);
    }

    public function getTipoDescricao() {
        if ($this->isEntrada()) {
            return "Entrada";
        }
        if ($this->isSaida()) {
            return "Saída";
        }
        if ($this->isAjuste()) {
            return "Ajuste de inventário";
        }
        return "";
    }

}
