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

    /** Id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Nome da cor. */
    public function getNome() {
        return $this->nome;
    }

    /** Define o nome da cor. */
    public function setNome($nome) {
        $this->nome = $nome;
        return $this;
    }

    /** Cor em hexadecimal (#rrggbb). */
    public function getHex() {
        return $this->hex;
    }

    /** Define a cor em hexadecimal. */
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
            "nome" => $this->nome,
            "hex" => $this->hex
        ];
    }

}
