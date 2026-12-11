<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Totais do painel, calculados a partir das variações (não é tabela): cards da Visão geral
 * (produtos, unidades, baixo, semEstoque) e do Controle de estoque (variacoesBaixas, variacoesSem, limite).
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ModelResumo implements JsonSerializable {

    private $produtos = 0;
    private $unidades = 0;
    private $baixo = 0;
    private $semEstoque = 0;
    private $variacoesBaixas = 0;
    private $variacoesSem = 0;
    private $limite = ModelVariacao::LIMITE_ESTOQUE_BAIXO;

    /** Quantidade de produtos considerados no painel. */
    public function getProdutos() {
        return $this->produtos;
    }

    /** Define a quantidade de produtos considerados no painel. */
    public function setProdutos($produtos) {
        $this->produtos = $produtos;
        return $this;
    }

    /** Total de unidades em estoque (físico). */
    public function getUnidades() {
        return $this->unidades;
    }

    /** Define o total de unidades em estoque (físico). */
    public function setUnidades($unidades) {
        $this->unidades = $unidades;
        return $this;
    }

    /** Quantidade de produtos com estoque baixo. */
    public function getBaixo() {
        return $this->baixo;
    }

    /** Define a quantidade de produtos com estoque baixo. */
    public function setBaixo($baixo) {
        $this->baixo = $baixo;
        return $this;
    }

    /** Quantidade de produtos sem estoque. */
    public function getSemEstoque() {
        return $this->semEstoque;
    }

    /** Define a quantidade de produtos sem estoque. */
    public function setSemEstoque($semEstoque) {
        $this->semEstoque = $semEstoque;
        return $this;
    }

    /** Quantidade de variações com estoque baixo. */
    public function getVariacoesBaixas() {
        return $this->variacoesBaixas;
    }

    /** Define a quantidade de variações com estoque baixo. */
    public function setVariacoesBaixas($variacoesBaixas) {
        $this->variacoesBaixas = $variacoesBaixas;
        return $this;
    }

    /** Quantidade de variações sem estoque. */
    public function getVariacoesSem() {
        return $this->variacoesSem;
    }

    /** Define a quantidade de variações sem estoque. */
    public function setVariacoesSem($variacoesSem) {
        $this->variacoesSem = $variacoesSem;
        return $this;
    }

    /** Limite de unidades que define o estoque baixo. */
    public function getLimite() {
        return $this->limite;
    }

    /** Define o limite de unidades que define o estoque baixo. */
    public function setLimite($limite) {
        $this->limite = $limite;
        return $this;
    }

    /** Formato da API: os totais do painel (cards da Visão geral e do Controle de estoque). */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "produtos" => (int) $this->produtos,
            "unidades" => (int) $this->unidades,
            "baixo" => (int) $this->baixo,
            "semEstoque" => (int) $this->semEstoque,
            "variacoesBaixas" => (int) $this->variacoesBaixas,
            "variacoesSem" => (int) $this->variacoesSem,
            "limite" => (int) $this->limite
        ];
    }

}
