<?php

namespace Utils;

use DateTime;

/**
 * Funções úteis referentes a datas, no formato usado pelo banco de dados.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class DateUtils {

    const FORMATO_DATA = "Y-m-d";
    const FORMATO_HORA = "H:i:s";
    const FORMATO_DATA_HORA = "Y-m-d H:i:s";
    const FORMATO_EXIBICAO = "d/m/Y H:i";

    /**
     * Retorna a data atual no formato do banco: "2026-11-02".
     */
    public static function currentDate() {
        return date(self::FORMATO_DATA);
    }

    /**
     * Retorna a hora atual: "14:30:00".
     */
    public static function currentTime() {
        return date(self::FORMATO_HORA);
    }

    /**
     * Retorna a data e hora atuais no formato do banco: "2026-11-02 14:30:00".
     */
    public static function currentDateTime() {
        return date(self::FORMATO_DATA_HORA);
    }

    /**
     * Retorna a data e hora daqui a $minutos, no formato do banco (validade de tokens).
     */
    public static function currentDateTimeMaisMinutos($minutos) {
        return date(self::FORMATO_DATA_HORA, time() + (int) $minutos * 60);
    }

    /**
     * Data e hora do banco para exibir ("2026-11-02 14:30:00" vira "02/11/2026 14:30"); texto vazio ou inválido volta vazio.
     */
    public static function paraExibicao($dataHora) {
        $tempo = strtotime((string) $dataHora);
        if ($tempo === false) {
            return "";
        }
        return date(self::FORMATO_EXIBICAO, $tempo);
    }

    /**
     * O dia que fecha a contagem de $quantidade dias úteis (segunda a sexta, sem feriados) para trás a partir de $base (padrão:
     * hoje), contando a base se for útil: em "2026-11-09" (segunda) com 3, devolve a quinta "2026-11-05".
     */
    public static function getDiaUtilAtras($quantidade, $base = null) {
        if ($base === null) {
            $base = self::currentDate();
        }
        $dia = DateTime::createFromFormat("!" . self::FORMATO_DATA, $base);
        $contados = 0;
        while (true) {
            if ((int) $dia->format("N") <= 5) {
                $contados++;
            }
            if ($contados >= (int) $quantidade) {
                return $dia->format(self::FORMATO_DATA);
            }
            $dia->modify("-1 day");
        }
    }

    /**
     * Confere se o texto é data e hora reais no formato "2026-11-02 14:30" (sem segundos), como o campo da tela envia.
     */
    public static function isDataHoraValida($texto) {
        if (!is_string($texto)) {
            return false;
        }
        $data = DateTime::createFromFormat("!Y-m-d H:i", $texto);
        return $data !== false && $data->format("Y-m-d H:i") === $texto;
    }

    /**
     * Confere se o texto é uma data real no formato do banco ("2026-11-02"); "2026-02-31" e "02/11/2026" são inválidas.
     */
    public static function isDataValida($texto) {
        if (!is_string($texto)) {
            return false;
        }
        $data = DateTime::createFromFormat("!" . self::FORMATO_DATA, $texto);
        return $data !== false && $data->format(self::FORMATO_DATA) === $texto;
    }

    /**
     * Todas as datas de $de a $ate (inclusive, "AAAA-MM-DD" válidas), em ordem; [] se $de for depois de $ate.
     */
    public static function getDias($de, $ate) {
        $dia = DateTime::createFromFormat("!" . self::FORMATO_DATA, $de);
        $fim = DateTime::createFromFormat("!" . self::FORMATO_DATA, $ate);
        $dias = [];
        while ($dia <= $fim) {
            $dias[] = $dia->format(self::FORMATO_DATA);
            $dia->modify("+1 day");
        }
        return $dias;
    }

    /**
     * A data "AAAA-MM-DD" que fica $quantidade dias antes de $base (data válida); 0 dias devolve a própria base.
     */
    public static function getDiaAtras($quantidade, $base) {
        $dia = DateTime::createFromFormat("!" . self::FORMATO_DATA, $base);
        $dia->modify("-" . (int) $quantidade . " days");
        return $dia->format(self::FORMATO_DATA);
    }

    /**
     * Quantos dias há de $de a $ate, contando os dois (mesmo dia = 1); 0 se $de for depois de $ate.
     */
    public static function contarDias($de, $ate) {
        $inicio = DateTime::createFromFormat("!" . self::FORMATO_DATA, $de);
        $fim = DateTime::createFromFormat("!" . self::FORMATO_DATA, $ate);
        if ($inicio > $fim) {
            return 0;
        }
        return (int) $inicio->diff($fim)->days + 1;
    }

}
