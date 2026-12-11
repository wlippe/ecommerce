<?php

namespace Utils;

/**
 * Monta strings por concatenação encadeada, ignorando valores nulos.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class StringBuilder {

    private $texto = "";

    /**
     * Cria um novo builder vazio, para permitir o encadeamento direto.
     */
    public static function newInstance() {
        return new StringBuilder();
    }

    /**
     * Acrescenta o valor ao texto; null é ignorado, mas "0" e 0 são mantidos.
     */
    public function append($valor) {
        if ($valor !== null) {
            $this->texto .= $valor;
        }
        return $this;
    }

    /**
     * Acrescenta o separador padrão " - ".
     */
    public function appendSeparator() {
        return $this->append(" - ");
    }

    /** Devolve o texto montado. */
    public function toString() {
        return $this->texto;
    }

}
