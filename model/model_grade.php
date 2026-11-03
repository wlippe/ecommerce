<?php

namespace Model;

/**
 * Grade do produto: cada linha é um tamanho que o produto tem (P, M, G...), independente de haver estoque.
 * @author Walter Felipe Bachmann
 * @since 03/11/2026
 */
class ModelGrade {

    private $id;
    private $idProduto;
    private $idTamanho;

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

    public function getIdTamanho() {
        return $this->idTamanho;
    }

    public function setIdTamanho($idTamanho) {
        $this->idTamanho = $idTamanho;
        return $this;
    }

}
