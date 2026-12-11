<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\Dinheiro;

/**
 * Uma linha do ranking de mais vendidos (não é tabela): produto pelo nome da fotografia do item, peças e receita em centavos.
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ModelRanking implements JsonSerializable {

    private $produto;
    private $pecas = 0;
    private $receita = 0;

    /** Nome do produto (da fotografia do item). */
    public function getProduto() {
        return $this->produto;
    }

    /** Define o nome do produto (da fotografia do item). */
    public function setProduto($produto) {
        $this->produto = $produto;
        return $this;
    }

    /** Quantidade de peças vendidas. */
    public function getPecas() {
        return $this->pecas;
    }

    /** Define a quantidade de peças vendidas. */
    public function setPecas($pecas) {
        $this->pecas = (int) $pecas;
        return $this;
    }

    /** Receita do produto no período, em centavos. */
    public function getReceita() {
        return $this->receita;
    }

    /** Define a receita do produto no período, em centavos. */
    public function setReceita($receita) {
        $this->receita = (int) $receita;
        return $this;
    }

    /**
     * Formato da API: {produto, pecas, receita (reais)}.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "produto" => $this->produto,
            "pecas" => $this->pecas,
            "receita" => Dinheiro::paraDecimal($this->receita)
        ];
    }

}
