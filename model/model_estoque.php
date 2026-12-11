<?php

namespace Model;

/**
 * Movimentação de estoque de uma variação: entrada, saída ou ajuste de inventário.
 * O saldo resultante guarda a quantidade da variação logo após a movimentação. Sem usuário (idUsuario null) é uma
 * movimentação automática do sistema; idPedido liga a baixa ao pedido.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ModelEstoque {

    const TIPO_ENTRADA = 1;
    const TIPO_SAIDA = 2;
    const TIPO_AJUSTE = 3;

    private $id;
    private $idVariacao;
    private $idUsuario;
    private $idPedido;
    private $tipo;
    private $quantidade;
    private $saldoResultante;
    private $referencia;
    private $observacoes;
    private $criadoEm;

    /** Id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Id da variação (cor e tamanho). */
    public function getIdVariacao() {
        return $this->idVariacao;
    }

    /** Define o id da variação. */
    public function setIdVariacao($idVariacao) {
        $this->idVariacao = $idVariacao;
        return $this;
    }

    /** Id do usuário. */
    public function getIdUsuario() {
        return $this->idUsuario;
    }

    /** Define o id do usuário. */
    public function setIdUsuario($idUsuario) {
        $this->idUsuario = $idUsuario;
        return $this;
    }

    /** Id do pedido. */
    public function getIdPedido() {
        return $this->idPedido;
    }

    /** Define o id do pedido. */
    public function setIdPedido($idPedido) {
        $this->idPedido = $idPedido;
        return $this;
    }

    /** Movimentação automática, sem usuário. */
    public function isSistema() {
        return $this->idUsuario === null;
    }

    /** Tipo da movimentação (TIPO_*). */
    public function getTipo() {
        return $this->tipo;
    }

    /** Define o tipo da movimentação. */
    public function setTipo($tipo) {
        $this->tipo = $tipo;
        return $this;
    }

    /** Quantidade movimentada. */
    public function getQuantidade() {
        return $this->quantidade;
    }

    /** Define a quantidade movimentada. */
    public function setQuantidade($quantidade) {
        $this->quantidade = $quantidade;
        return $this;
    }

    /** Saldo do estoque depois da movimentação. */
    public function getSaldoResultante() {
        return $this->saldoResultante;
    }

    /** Define o saldo depois da movimentação. */
    public function setSaldoResultante($saldoResultante) {
        $this->saldoResultante = $saldoResultante;
        return $this;
    }

    /** Referência da movimentação. */
    public function getReferencia() {
        return $this->referencia;
    }

    /** Define a referência. */
    public function setReferencia($referencia) {
        $this->referencia = $referencia;
        return $this;
    }

    /** Observações da movimentação. */
    public function getObservacoes() {
        return $this->observacoes;
    }

    /** Define as observações. */
    public function setObservacoes($observacoes) {
        $this->observacoes = $observacoes;
        return $this;
    }

    /** Data e hora de criação. */
    public function getCriadoEm() {
        return $this->criadoEm;
    }

    /** Define a data de criação. */
    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    /** Movimentação de entrada. */
    public function isEntrada() {
        return (int) $this->tipo === self::TIPO_ENTRADA;
    }

    /** Movimentação de saída. */
    public function isSaida() {
        return (int) $this->tipo === self::TIPO_SAIDA;
    }

    /** Ajuste de inventário. */
    public function isAjuste() {
        return (int) $this->tipo === self::TIPO_AJUSTE;
    }

    /**
     * Saldo da variação após a movimentação: entrada soma, saída subtrai e ajuste define a quantidade final.
     * Saída maior que o estoque resulta em saldo negativo, que quem chama deve recusar.
     */
    public function calcularSaldo($atual) {
        $quantidade = (int) $this->quantidade;
        if ($this->isEntrada()) {
            return (int) $atual + $quantidade;
        }
        if ($this->isSaida()) {
            return (int) $atual - $quantidade;
        }
        return $quantidade;
    }

    /**
     * Quantidade mínima aceita: ajuste pode zerar o estoque (0), entrada e saída precisam de pelo menos 1.
     */
    public function getQuantidadeMinima() {
        if ($this->isAjuste()) {
            return 0;
        }
        return 1;
    }

    /**
     * Valida o tipo contra a lista fixa de tipos aceitos.
     */
    public static function isTipoValido($tipo) {
        return in_array((int) $tipo, [self::TIPO_ENTRADA, self::TIPO_SAIDA, self::TIPO_AJUSTE], true);
    }

    /**
     * Converte o texto da tela ("Entrada", "Saída", "Ajuste de inventário") no tipo; null se não reconhecer.
     */
    public static function getTipoPorDescricao($descricao) {
        $texto = mb_strtolower(trim((string) $descricao));
        if ($texto === "entrada") {
            return self::TIPO_ENTRADA;
        }
        if ($texto === "saída" || $texto === "saida") {
            return self::TIPO_SAIDA;
        }
        if ($texto === "ajuste de inventário" || $texto === "ajuste") {
            return self::TIPO_AJUSTE;
        }
        return null;
    }

    /** Texto do tipo da movimentação. */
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
