<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Relatório por categoria, cor e tamanho do período (não é tabela): três listas de ModelGrupo (peças e receita dos pedidos pagos).
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ModelSegmento implements JsonSerializable {

    const SEM_CATEGORIA = "Sem categoria";
    const PRODUTO_REMOVIDO = "Produto removido";

    private $de;
    private $ate;
    private $categorias = [];
    private $cores = [];
    private $tamanhos = [];

    /** Primeiro dia do período (AAAA-MM-DD). */
    public function getDe() {
        return $this->de;
    }

    /** Define o primeiro dia do período (AAAA-MM-DD). */
    public function setDe($de) {
        $this->de = $de;
        return $this;
    }

    /** Último dia do período (AAAA-MM-DD, inclusivo). */
    public function getAte() {
        return $this->ate;
    }

    /** Define o último dia do período (AAAA-MM-DD, inclusivo). */
    public function setAte($ate) {
        $this->ate = $ate;
        return $this;
    }

    /** Peças e receita por categoria (ModelGrupo[]). */
    public function getCategorias() {
        return $this->categorias;
    }

    /** Define as peças e receita por categoria (ModelGrupo[]). */
    public function setCategorias($categorias) {
        $this->categorias = $categorias;
        return $this;
    }

    /** Peças e receita por cor (ModelGrupo[]). */
    public function getCores() {
        return $this->cores;
    }

    /** Define as peças e receita por cor (ModelGrupo[]). */
    public function setCores($cores) {
        $this->cores = $cores;
        return $this;
    }

    /** Peças e receita por tamanho (ModelGrupo[]). */
    public function getTamanhos() {
        return $this->tamanhos;
    }

    /** Define as peças e receita por tamanho (ModelGrupo[]). */
    public function setTamanhos($tamanhos) {
        $this->tamanhos = $tamanhos;
        return $this;
    }

    /**
     * Formato da API: {de, ate, categorias, cores, tamanhos}, cada lista de {nome, quantidade (peças), valor (receita em reais)}.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $json = ["de" => $this->de, "ate" => $this->ate];
        if ($this->categorias !== null) {
            $json["categorias"] = $this->categorias;
        }
        $json["cores"] = $this->cores;
        $json["tamanhos"] = $this->tamanhos;
        return $json;
    }

}
