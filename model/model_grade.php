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

    /** Retorna o id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Retorna o id do produto. */
    public function getIdProduto() {
        return $this->idProduto;
    }

    /** Define o id do produto. */
    public function setIdProduto($idProduto) {
        $this->idProduto = $idProduto;
        return $this;
    }

    /** Retorna o id do tamanho. */
    public function getIdTamanho() {
        return $this->idTamanho;
    }

    /** Define o id do tamanho. */
    public function setIdTamanho($idTamanho) {
        $this->idTamanho = $idTamanho;
        return $this;
    }

}
