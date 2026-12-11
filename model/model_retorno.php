<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Relatório de devoluções do período (não é tabela): devoluções abertas (criadas no período), taxa sobre os pedidos pagos do
 * período, quantidade por situação (ModelGrupo), motivos recentes (ModelMotivo) e, das concluídas, peças que voltaram ao estoque
 * e peças avariadas. Voltaram = entradas em estoque com o id do pedido; avaria = comprado menos voltou (nunca negativo).
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ModelRetorno implements JsonSerializable {

    private $de;
    private $ate;
    private $abertas = 0;
    private $pedidosPagos = 0;
    private $situacoes = [];
    private $semMotivo = 0;
    private $motivos = [];
    private $avaliadas = 0;
    private $comprado = 0;
    private $voltaram = 0;

    /** Primeiro dia do período (AAAA-MM-DD). */
    public function getDe() {
        return $this->de;
    }

    /** Define o primeiro dia do período (AAAA-MM-DD). */
    public function setDe($de) {
        $this->de = $de;
        return $this;
    }

    /** Último dia do período (AAAA-MM-DD, inclusivo). */
    public function getAte() {
        return $this->ate;
    }

    /** Define o último dia do período (AAAA-MM-DD, inclusivo). */
    public function setAte($ate) {
        $this->ate = $ate;
        return $this;
    }

    /** Quantidade de devoluções criadas no período. */
    public function getAbertas() {
        return $this->abertas;
    }

    /** Define a quantidade de devoluções criadas no período. */
    public function setAbertas($abertas) {
        $this->abertas = (int) $abertas;
        return $this;
    }

    /** Quantidade de pedidos pagos do período (base da taxa de devolução). */
    public function getPedidosPagos() {
        return $this->pedidosPagos;
    }

    /** Define a quantidade de pedidos pagos do período (base da taxa de devolução). */
    public function setPedidosPagos($pedidosPagos) {
        $this->pedidosPagos = (int) $pedidosPagos;
        return $this;
    }

    /** Quantidade de devoluções por situação (ModelGrupo[]). */
    public function getSituacoes() {
        return $this->situacoes;
    }

    /** Define a quantidade de devoluções por situação (ModelGrupo[]). */
    public function setSituacoes($situacoes) {
        $this->situacoes = $situacoes;
        return $this;
    }

    /** Quantidade de devoluções sem motivo informado. */
    public function getSemMotivo() {
        return $this->semMotivo;
    }

    /** Define a quantidade de devoluções sem motivo informado. */
    public function setSemMotivo($semMotivo) {
        $this->semMotivo = (int) $semMotivo;
        return $this;
    }

    /** Motivos mais recentes (ModelMotivo[], texto livre). */
    public function getMotivos() {
        return $this->motivos;
    }

    /** Define os motivos mais recentes (ModelMotivo[], texto livre). */
    public function setMotivos($motivos) {
        $this->motivos = $motivos;
        return $this;
    }

    /** Quantidade de devoluções concluídas (avaliadas). */
    public function getAvaliadas() {
        return $this->avaliadas;
    }

    /** Define a quantidade de devoluções concluídas (avaliadas). */
    public function setAvaliadas($avaliadas) {
        $this->avaliadas = (int) $avaliadas;
        return $this;
    }

    /** Quantidade de peças compradas nos pedidos das devoluções concluídas. */
    public function getComprado() {
        return $this->comprado;
    }

    /** Define a quantidade de peças compradas nos pedidos das devoluções concluídas. */
    public function setComprado($comprado) {
        $this->comprado = (int) $comprado;
        return $this;
    }

    /** Quantidade de peças que voltaram ao estoque. */
    public function getVoltaram() {
        return $this->voltaram;
    }

    /** Define a quantidade de peças que voltaram ao estoque. */
    public function setVoltaram($voltaram) {
        $this->voltaram = (int) $voltaram;
        return $this;
    }

    /** Peças que não voltaram ao estoque (comprado menos voltaram, nunca negativo). */
    public function getAvariadas() {
        return max(0, $this->comprado - $this->voltaram);
    }

    /**
     * Devoluções sobre pedidos pagos, em % com uma casa; null sem pedidos pagos no período (a tela mostra "—").
     */
    public function getTaxa() {
        if ($this->pedidosPagos < 1) {
            return null;
        }
        return round($this->abertas / $this->pedidosPagos * 100, 1);
    }

    /**
     * Formato da API: {de, ate, abertas, pedidosPagos, taxa, situacoes, semMotivo, motivos, avaliadas, comprado, voltaram, avariadas}.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "de" => $this->de,
            "ate" => $this->ate,
            "abertas" => $this->abertas,
            "pedidosPagos" => $this->pedidosPagos,
            "taxa" => $this->getTaxa(),
            "situacoes" => $this->situacoes,
            "semMotivo" => $this->semMotivo,
            "motivos" => $this->motivos,
            "avaliadas" => $this->avaliadas,
            "comprado" => $this->comprado,
            "voltaram" => $this->voltaram,
            "avariadas" => $this->getAvariadas()
        ];
    }

}
