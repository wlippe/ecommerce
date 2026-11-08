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

    public function getIdPedido() {
        return $this->idPedido;
    }

    public function setIdPedido($idPedido) {
        $this->idPedido = $idPedido;
        return $this;
    }

    public function isSistema() {
        return $this->idUsuario === null;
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
