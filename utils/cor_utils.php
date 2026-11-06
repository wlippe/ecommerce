<?php

namespace Utils;

/**
 * Funções úteis de cores no formato #rrggbb.
 * @author Walter Felipe Bachmann
 * @since 06/11/2026
 */
class CorUtils {

    const BRANCO = "#ffffff";

    /**
     * Indica se o valor é uma cor #rrggbb.
     */
    public static function isHex($cor) {
        return is_string($cor) && preg_match("/^#[0-9a-fA-F]{6}$/", $cor) === 1;
    }

    /**
     * Mistura a cor com branco: o percentual (0 a 100) é da cor e o resto é branco, como o color-mix do CSS.
     */
    public static function misturarComBranco($cor, $percentual) {
        $fracao = max(0, min(100, (float) $percentual)) / 100;
        $resultado = "#";
        foreach ([1, 3, 5] as $inicio) {
            $canal = hexdec(substr($cor, $inicio, 2));
            $misturado = (int) round($canal * $fracao + 255 * (1 - $fracao));
            $resultado .= str_pad(dechex($misturado), 2, "0", STR_PAD_LEFT);
        }
        return $resultado;
    }

}
