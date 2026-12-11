<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Tamanho de roupa (PP, P, M...); a ordem define a sequência de exibição.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ModelTamanho implements JsonSerializable {

    private $id;
    private $nome;
    private $ordem = 0;

    /** Id do tamanho. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do tamanho. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Nome do tamanho (P, M, GG...). */
    public function getNome() {
        return $this->nome;
    }

    /** Define o nome do tamanho (P, M, GG...). */
    public function setNome($nome) {
        $this->nome = $nome;
        return $this;
    }

    /** Posição do tamanho na sequência de exibição. */
    public function getOrdem() {
        return $this->ordem;
    }

    /** Define a posição do tamanho na sequência de exibição. */
    public function setOrdem($ordem) {
        $this->ordem = $ordem;
        return $this;
    }

    /**
     * Formato da API: {id, name}.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "id" => (int) $this->id,
            "nome" => $this->nome
        ];
    }

}
