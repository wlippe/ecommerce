<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\Dinheiro;

/**
 * Relatório de estoque (não é tabela), sem produtos arquivados: peças físicas, reservadas e disponíveis, valor a custo (só de
 * quem tem custo) e a preço de venda (preço cobrado hoje), em centavos, e quantos produtos com estoque estão sem custo.
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ModelInventario implements JsonSerializable {

    private $produtos = 0;
    private $produtosSemCusto = 0;
    private $fisico = 0;
    private $reservado = 0;
    private $disponivel = 0;
    private $valorCusto = 0;
    private $valorVenda = 0;

    /** Retorna a quantidade de produtos. */
    public function getProdutos() {
        return $this->produtos;
    }

    /** Define a quantidade de produtos. */
    public function setProdutos($produtos) {
        $this->produtos = (int) $produtos;
        return $this;
    }

    /** Retorna a quantidade de produtos sem custo. */
    public function getProdutosSemCusto() {
        return $this->produtosSemCusto;
    }

    /** Define a quantidade de produtos sem custo. */
    public function setProdutosSemCusto($produtosSemCusto) {
        $this->produtosSemCusto = (int) $produtosSemCusto;
        return $this;
    }

    /** Retorna o estoque físico total. */
    public function getFisico() {
        return $this->fisico;
    }

    /** Define o estoque físico total. */
    public function setFisico($fisico) {
        $this->fisico = (int) $fisico;
        return $this;
    }

    /** Retorna a quantidade reservada por pedidos aguardando. */
    public function getReservado() {
        return $this->reservado;
    }

    /** Define a quantidade reservada por pedidos aguardando. */
    public function setReservado($reservado) {
        $this->reservado = (int) $reservado;
        return $this;
    }

    /** Retorna a quantidade disponível (físico menos reservado). */
    public function getDisponivel() {
        return $this->disponivel;
    }

    /** Define a quantidade disponível (físico menos reservado). */
    public function setDisponivel($disponivel) {
        $this->disponivel = (int) $disponivel;
        return $this;
    }

    /** Retorna o valor do estoque a custo. */
    public function getValorCusto() {
        return $this->valorCusto;
    }

    /** Define o valor do estoque a custo. */
    public function setValorCusto($valorCusto) {
        $this->valorCusto = (int) $valorCusto;
        return $this;
    }

    /** Retorna o valor do estoque a preço de venda. */
    public function getValorVenda() {
        return $this->valorVenda;
    }

    /** Define o valor do estoque a preço de venda. */
    public function setValorVenda($valorVenda) {
        $this->valorVenda = (int) $valorVenda;
        return $this;
    }

    /**
     * Formato da API: {produtos, produtosSemCusto, fisico, reservado, disponivel, valorCusto, valorVenda (reais)}.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "produtos" => $this->produtos,
            "produtosSemCusto" => $this->produtosSemCusto,
            "fisico" => $this->fisico,
            "reservado" => $this->reservado,
            "disponivel" => $this->disponivel,
            "valorCusto" => Dinheiro::paraDecimal($this->valorCusto),
            "valorVenda" => Dinheiro::paraDecimal($this->valorVenda)
        ];
    }

}
