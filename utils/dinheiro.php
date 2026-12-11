<?php

namespace Utils;

/**
 * Valores em dinheiro como centavos inteiros: converte o decimal do banco ("123.45") sem float e faz as contas em inteiros.
 * @author Walter Felipe Bachmann
 * @since 07/11/2026
 */
class Dinheiro {

    /**
     * Converte o decimal do banco ("123.45", "10", "9.9") em centavos inteiros (12345, 1000, 990); null se inválido.
     * Casas além da segunda são descartadas (o banco guarda DECIMAL(10,2)).
     */
    public static function paraCentavos($valor) {
        if (is_int($valor)) {
            return $valor * 100;
        }
        if (!is_string($valor) || preg_match("/^(-?)(\d+)(?:\.(\d*))?$/", trim($valor), $partes) !== 1) {
            return null;
        }

        $fracao = "";
        if (isset($partes[3])) {
            $fracao = $partes[3];
        }
        $centavos = (int) $partes[2] * 100 + (int) str_pad(substr($fracao, 0, 2), 2, "0");
        if ($partes[1] === "-") {
            return -$centavos;
        }
        return $centavos;
    }

    /**
     * Valor unitário (centavos) vezes a quantidade, em centavos.
     */
    public static function multiplicar($centavos, $quantidade) {
        return (int) $centavos * (int) $quantidade;
    }

    /**
     * Percentual sobre um valor, em centavos, arredondado para o centavo mais próximo (metade para cima), só com inteiros.
     * O percentual vem em centésimos de ponto percentual: 10,5% = 1050 (o DECIMAL(5,2) do banco pelo paraCentavos).
     */
    public static function percentual($centavos, $centesimos) {
        return intdiv((int) $centavos * (int) $centesimos + 5000, 10000);
    }

    /**
     * Soma uma lista de valores em centavos.
     */
    public static function somar($valores) {
        $total = 0;
        foreach ($valores as $valor) {
            $total += (int) $valor;
        }
        return $total;
    }

    /**
     * Centavos em reais para o JSON (12345 vira 123.45), o formato que o filtro brl do front já usa.
     */
    public static function paraDecimal($centavos) {
        return (int) $centavos / 100;
    }

    /**
     * Centavos no texto decimal do banco (12345 vira "123.45"), sem passar por float: valores gravados no pedido.
     */
    public static function paraTexto($centavos) {
        $centavos = (int) $centavos;
        $sinal = "";
        if ($centavos < 0) {
            $sinal = "-";
            $centavos = -$centavos;
        }
        return $sinal . intdiv($centavos, 100) . "." . str_pad((string) ($centavos % 100), 2, "0", STR_PAD_LEFT);
    }

    /**
     * Centavos no formato da loja para texto de e-mail (12345 vira "R$ 123,45", 123456 vira "R$ 1.234,56").
     */
    public static function paraReais($centavos) {
        return "R$ " . number_format((int) $centavos / 100, 2, ",", ".");
    }

}
