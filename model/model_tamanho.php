<?php

namespace Model;

/**
 * Tamanho de roupa (PP, P, M...); a ordem define a sequência de exibição.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ModelTamanho {

    private $id;
    private $nome;
    private $ordem = 0;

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

    public function getOrdem() {
        return $this->ordem;
    }

    public function setOrdem($ordem) {
        $this->ordem = $ordem;
        return $this;
    }

}
