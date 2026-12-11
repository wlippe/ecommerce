<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\Dinheiro;

/**
 * Um dia da série de vendas do relatório (não é tabela): pedidos pagos, faturamento em centavos e peças do dia.
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ModelDia implements JsonSerializable {

    private $data;
    private $pedidos = 0;
    private $faturamento = 0;
    private $pecas = 0;

    /** Data. */
    public function getData() {
        return $this->data;
    }

    /** Define a data. */
    public function setData($data) {
        $this->data = $data;
        return $this;
    }

    /** Pedidos. */
    public function getPedidos() {
        return $this->pedidos;
    }

    /** Define os pedidos pagos do dia. */
    public function setPedidos($pedidos) {
        $this->pedidos = (int) $pedidos;
        return $this;
    }

    /** Faturamento do dia em centavos. */
    public function getFaturamento() {
        return $this->faturamento;
    }

    /** Define o faturamento do dia em centavos. */
    public function setFaturamento($faturamento) {
        $this->faturamento = (int) $faturamento;
        return $this;
    }

    /** Quantidade de peças. */
    public function getPecas() {
        return $this->pecas;
    }

    /** Define as peças vendidas no dia. */
    public function setPecas($pecas) {
        $this->pecas = (int) $pecas;
        return $this;
    }

    /**
     * Formato da API: {data, pedidos, faturamento (em reais), pecas}.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "data" => $this->data,
            "pedidos" => $this->pedidos,
            "faturamento" => Dinheiro::paraDecimal($this->faturamento),
            "pecas" => $this->pecas
        ];
    }

}
