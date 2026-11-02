<?php

namespace Utils;

/**
 * Conversão entre valores PHP e JSON com as opções padrão do projeto.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class Json {

    /**
     * Converte o valor para JSON mantendo acentos. Lança JsonException se não conseguir.
     * Objetos só são serializados se implementarem JsonSerializable.
     */
    public static function encode($valor) {
        return json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * Converte o texto JSON em objetos (stdClass), nunca em array associativo.
     * Retorna null se o texto estiver vazio ou for inválido.
     */
    public static function decode($texto) {
        if (!is_string($texto) || trim($texto) === "") {
            return null;
        }
        $valor = json_decode($texto, false, 64);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }
        return $valor;
    }

}
