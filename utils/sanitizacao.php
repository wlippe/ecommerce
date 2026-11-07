<?php

namespace Utils;

/**
 * Limpa e converte (cast) os dados vindos do frontend para o tipo esperado.
 * Valor ausente, inválido ou do tipo errado vira null, para o Validate tratar como não informado.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class Sanitizacao {

    /**
     * Retorna o texto sem espaços nas pontas e sem caracteres de controle (mantém quebra de linha e tab).
     */
    public static function texto($valor) {
        if (!is_string($valor) && !is_int($valor) && !is_float($valor)) {
            return null;
        }

        $texto = preg_replace("/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u", "", trim((string) $valor));
        if ($texto === null || $texto === "") {
            return null;
        }
        return $texto;
    }

    /**
     * Lista de textos (campo[] do formulário ou array do JSON), cada um limpo como em texto(); itens inválidos são descartados.
     * Valor que não é lista vira lista vazia.
     */
    public static function listaTexto($valor) {
        $lista = [];
        if (!is_array($valor)) {
            return $lista;
        }
        foreach ($valor as $item) {
            $texto = self::texto($item);
            if ($texto !== null) {
                $lista[] = $texto;
            }
        }
        return $lista;
    }

    /**
     * Retorna o valor como int, aceitando apenas números inteiros ("10", 10).
     */
    public static function inteiro($valor) {
        if (is_bool($valor) || is_array($valor) || is_object($valor)) {
            return null;
        }

        $inteiro = filter_var(trim((string) $valor), FILTER_VALIDATE_INT);
        if ($inteiro === false) {
            return null;
        }
        return $inteiro;
    }

    /**
     * Retorna o valor como float. Com vírgula, é o formato brasileiro ("10,5", "1.234,56"); sem vírgula, o ponto é a casa
     * decimal ("10.5", "1.234" = 1,234, como o front envia os números), exceto com dois ou mais grupos de milhar ("1.234.567").
     */
    public static function decimal($valor) {
        if (is_int($valor) || is_float($valor)) {
            return (float) $valor;
        }
        if (!is_string($valor)) {
            return null;
        }

        $texto = trim($valor);
        if (strpos($texto, ",") !== false) {
            $texto = str_replace(".", "", $texto);
            $texto = str_replace(",", ".", $texto);
        } else if (preg_match("/^-?[0-9]{1,3}(\.[0-9]{3}){2,}$/", $texto) === 1) {
            $texto = str_replace(".", "", $texto);
        }

        $decimal = filter_var($texto, FILTER_VALIDATE_FLOAT);
        if ($decimal === false) {
            return null;
        }
        return $decimal;
    }

    /**
     * Retorna só os dígitos do texto (telefone digitado com máscara); null se não sobrar nenhum.
     */
    public static function digitos($valor) {
        $texto = self::texto($valor);
        if ($texto === null) {
            return null;
        }
        $digitos = preg_replace("/\D/", "", $texto);
        if ($digitos === null || $digitos === "") {
            return null;
        }
        return $digitos;
    }

    /**
     * Retorna o e-mail em minúsculas e sem espaços nas pontas (a validação do formato é do Validate).
     */
    public static function email($valor) {
        $email = self::texto($valor);
        if ($email === null) {
            return null;
        }
        return strtolower($email);
    }

    /**
     * Retorna true/false para "1", "true", "on", "sim"... e "0", "false", "off", "nao"...; null se não reconhecer.
     */
    public static function booleano($valor) {
        if (is_bool($valor)) {
            return $valor;
        }
        if (!is_string($valor) && !is_int($valor)) {
            return null;
        }

        $texto = strtolower(trim((string) $valor));
        if ($texto === "sim") {
            return true;
        }
        if ($texto === "nao" || $texto === "não") {
            return false;
        }
        return filter_var($texto, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }

}
