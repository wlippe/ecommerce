<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Cor disponível para as variações dos produtos, com o tom em hexadecimal (#rrggbb).
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ModelCor implements JsonSerializable {

    private $id;
    private $nome;
    private $hex;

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

    public function getHex() {
        return $this->hex;
    }

    public function setHex($hex) {
        $this->hex = $hex;
        return $this;
    }

    /**
     * Formato da API: {id, name, hex}.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "id" => (int) $this->id,
            "name" => $this->nome,
            "hex" => $this->hex
        ];
    }

}
