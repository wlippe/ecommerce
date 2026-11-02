<?php

namespace Model;

/**
 * Variação do produto (cor x tamanho) com a quantidade em estoque.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ModelProdutoVariacao {

    const LIMITE_ESTOQUE_BAIXO = 5;

    private $id;
    private $idProduto;
    private $idCor;
    private $idTamanho;
    private $quantidade = 0;

    public function getId() {
        return $this->id;
    }

    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    public function getIdProduto() {
        return $this->idProduto;
    }

    public function setIdProduto($idProduto) {
        $this->idProduto = $idProduto;
        return $this;
    }

    public function getIdCor() {
        return $this->idCor;
    }

    public function setIdCor($idCor) {
        $this->idCor = $idCor;
        return $this;
    }

    public function getIdTamanho() {
        return $this->idTamanho;
    }

    public function setIdTamanho($idTamanho) {
        $this->idTamanho = $idTamanho;
        return $this;
    }

    public function getQuantidade() {
        return $this->quantidade;
    }

    public function setQuantidade($quantidade) {
        $this->quantidade = $quantidade;
        return $this;
    }

    public function isSemEstoque() {
        return (int) $this->quantidade <= 0;
    }

    /**
     * Estoque baixo: tem unidades, mas no máximo LIMITE_ESTOQUE_BAIXO.
     */
    public function isEstoqueBaixo() {
        return !$this->isSemEstoque() && (int) $this->quantidade <= self::LIMITE_ESTOQUE_BAIXO;
    }

}
