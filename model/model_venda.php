<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\Dinheiro;

/**
 * Relatório de vendas do período (não é tabela): pedidos pagos, faturamento em centavos, peças e a série por dia (ModelDia).
 * Pedido pago = pagamento aprovado, situação pago, revisão ou concluído, pela data do pagamento (pago_em).
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ModelVenda implements JsonSerializable {

    private $de;
    private $ate;
    private $pedidos = 0;
    private $faturamento = 0;
    private $pecas = 0;
    private $dias = [];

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

    /** Quantidade de pedidos pagos no período. */
    public function getPedidos() {
        return $this->pedidos;
    }

    /** Define a quantidade de pedidos pagos no período. */
    public function setPedidos($pedidos) {
        $this->pedidos = (int) $pedidos;
        return $this;
    }

    /** Faturamento do período (soma dos totais dos pedidos pagos), em centavos. */
    public function getFaturamento() {
        return $this->faturamento;
    }

    /** Define o faturamento do período (soma dos totais dos pedidos pagos), em centavos. */
    public function setFaturamento($faturamento) {
        $this->faturamento = (int) $faturamento;
        return $this;
    }

    /** Quantidade de peças vendidas no período. */
    public function getPecas() {
        return $this->pecas;
    }

    /** Define a quantidade de peças vendidas no período. */
    public function setPecas($pecas) {
        $this->pecas = (int) $pecas;
        return $this;
    }

    /** Série por dia do período (ModelDia[]). */
    public function getDias() {
        return $this->dias;
    }

    /** Define a série por dia do período (ModelDia[]). */
    public function setDias($dias) {
        $this->dias = $dias;
        return $this;
    }

    /**
     * Ticket médio em centavos (faturamento dividido pelos pedidos, arredondado); 0 sem pedidos.
     */
    public function getTicketMedio() {
        if ($this->pedidos < 1) {
            return 0;
        }
        return (int) round($this->faturamento / $this->pedidos);
    }

    /**
     * Formato da API: {de, ate, pedidos, faturamento, ticketMedio (reais), pecas, dias: ModelDia[]}.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "de" => $this->de,
            "ate" => $this->ate,
            "pedidos" => $this->pedidos,
            "faturamento" => Dinheiro::paraDecimal($this->faturamento),
            "ticketMedio" => Dinheiro::paraDecimal($this->getTicketMedio()),
            "pecas" => $this->pecas,
            "dias" => $this->dias
        ];
    }

}
