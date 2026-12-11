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
    private $guia;

    const TAMANHO_GUIA = 3000;

    /** Retorna o id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Retorna o nome. */
    public function getNome() {
        return $this->nome;
    }

    /** Define o nome. */
    public function setNome($nome) {
        $this->nome = $nome;
        return $this;
    }

    /** Retorna o guia de medidas da modelagem (texto puro). */
    public function getGuia() {
        return $this->guia;
    }

    /** Define o guia de medidas da modelagem (texto puro). */
    public function setGuia($guia) {
        $this->guia = $guia;
        return $this;
    }

    /**
     * Formato da API: {id, nome, guia} (guia: texto puro do guia de medidas, ou null).
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "id" => (int) $this->id,
            "nome" => $this->nome,
            "guia" => $this->guia
        ];
    }

}
