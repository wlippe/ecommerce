<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Modelagem da camiseta (tipo de corte: T-shirt, Oversize, Slim...).
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ModelModelagem implements JsonSerializable {

    private $id;
    private $nome;

    public function getId() {
        return $this->id;
    }

    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    public function getNome() {
        return $this->nome;
    }

    public function setNome($nome) {
        $this->nome = $nome;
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
