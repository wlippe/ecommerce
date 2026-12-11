<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Categoria do produto (Básicas, Estampadas...): uma por produto, opcional; inativa some do filtro e do cadastro novo.
 * @author Walter Felipe Bachmann
 * @since 29/11/2026
 */
class ModelCategoria implements JsonSerializable {

    private $id;
    private $nome;
    private $ordem = 0;
    private $ativo = 1;

    /** Id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Nome. */
    public function getNome() {
        return $this->nome;
    }

    /** Define o nome. */
    public function setNome($nome) {
        $this->nome = $nome;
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

    /** Indica se está ativo. */
    public function getAtivo() {
        return $this->ativo;
    }

    /** Define se está ativo. */
    public function setAtivo($ativo) {
        $this->ativo = $ativo;
        return $this;
    }

    /** Categoria visível no filtro da vitrine. */
    public function isAtivo() {
        return (int) $this->ativo === 1;
    }

    /**
     * Formato da API: {id, nome, ordem, ativo}.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "id" => (int) $this->id,
            "nome" => $this->nome,
            "ordem" => (int) $this->ordem,
            "ativo" => $this->isAtivo()
        ];
    }

}
