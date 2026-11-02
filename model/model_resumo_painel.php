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
class ModelResumoPainel implements JsonSerializable {

    private $produtos = 0;
    private $unidades = 0;
    private $baixo = 0;
    private $semEstoque = 0;
    private $variacoesBaixas = 0;
    private $variacoesSem = 0;
    private $limite = ModelProdutoVariacao::LIMITE_ESTOQUE_BAIXO;

    public function getProdutos() {
        return $this->produtos;
    }

    public function setProdutos($produtos) {
        $this->produtos = $produtos;
        return $this;
    }

    public function getUnidades() {
        return $this->unidades;
    }

    public function setUnidades($unidades) {
        $this->unidades = $unidades;
        return $this;
    }

    public function getBaixo() {
        return $this->baixo;
    }

    public function setBaixo($baixo) {
        $this->baixo = $baixo;
        return $this;
    }

    public function getSemEstoque() {
        return $this->semEstoque;
    }

    public function setSemEstoque($semEstoque) {
        $this->semEstoque = $semEstoque;
        return $this;
    }

    public function getVariacoesBaixas() {
        return $this->variacoesBaixas;
    }

    public function setVariacoesBaixas($variacoesBaixas) {
        $this->variacoesBaixas = $variacoesBaixas;
        return $this;
    }

    public function getVariacoesSem() {
        return $this->variacoesSem;
    }

    public function setVariacoesSem($variacoesSem) {
        $this->variacoesSem = $variacoesSem;
        return $this;
    }

    public function getLimite() {
        return $this->limite;
    }

    public function setLimite($limite) {
        $this->limite = $limite;
        return $this;
    }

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
