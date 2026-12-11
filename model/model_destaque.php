<?php

namespace Model;

/**
 * Produto escolhido à mão para uma seção da home do tipo manual, na posição de "ordem".
 * @author Walter Felipe Bachmann
 * @since 29/11/2026
 */
class ModelDestaque {

    private $id;
    private $idSecao;
    private $idProduto;
    private $ordem = 0;

    /** Id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Id da seção da home. */
    public function getIdSecao() {
        return $this->idSecao;
    }

    /** Define o id da seção. */
    public function setIdSecao($idSecao) {
        $this->idSecao = $idSecao;
        return $this;
    }

    /** Id do produto. */
    public function getIdProduto() {
        return $this->idProduto;
    }

    /** Define o id do produto. */
    public function setIdProduto($idProduto) {
        $this->idProduto = $idProduto;
        return $this;
    }

    /** Posição de exibição. */
    public function getOrdem() {
        return $this->ordem;
    }

    /** Define a posição de exibição. */
    public function setOrdem($ordem) {
        $this->ordem = $ordem;
        return $this;
    }

}
