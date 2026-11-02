<?php

namespace Utils;

/**
 * Classe utilitária para criação de novas strings concatenadas.
 * @author Walter Felipe Bachmann
 */
class StringBuilder {

    private string $texto = "";

    public static function newInstance() {
        return new StringBuilder();
    }

    public function append($value) {
        if ($value != null) {
            $this->texto = $this->texto . $value;
        }
        return $this;
    }

    public function appendSeparator() {
        return $this->append(" - ");
    }

    public function toString() {
        return $this->texto;
    }

}
