<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Produto marcado com o coração pelo cliente (E51). Um por cliente e produto; o cliente favorita pela página do produto
 * ou pelo card do catálogo e vê a lista em /conta/favoritos (só os publicados).
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class ModelFavorito implements JsonSerializable {

    const LIMITE_POR_CLIENTE = 200;

    private $id;
    private $idUsuario;
    private $idProduto;
    private $criadoEm;
    private $produto;

    /** Retorna o id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Retorna o id do usuário. */
    public function getIdUsuario() {
        return $this->idUsuario;
    }

    /** Define o id do usuário. */
    public function setIdUsuario($idUsuario) {
        $this->idUsuario = $idUsuario;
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

    /** Retorna a data e hora de criação (AAAA-MM-DD HH:MM:SS). */
    public function getCriadoEm() {
        return $this->criadoEm;
    }

    /** Define a data e hora de criação (AAAA-MM-DD HH:MM:SS). */
    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    /** Retorna o produto. */
    public function getProduto() {
        return $this->produto;
    }

    /** Define o produto. */
    public function setProduto($produto) {
        $this->produto = $produto;
        return $this;
    }

    /** Formato do favorito na API (sem o produto, que a lista carrega à parte). */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "id" => (int) $this->id,
            "idProduto" => (int) $this->idProduto,
            "criadoEm" => $this->criadoEm
        ];
    }

}
