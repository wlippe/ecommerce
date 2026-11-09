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
     * hoje), contando a própria base se for útil. Em "2026-11-09" (segunda) com 3: quinta "2026-11-05". Um instante anterior
     * a este dia, às 00:00, já passou de $quantidade dias úteis completos até a base (sexta para segunda conta 1).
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
     * Confere se o texto é uma data real no formato do banco ("2026-11-02"); "2026-02-31" e "02/11/2026" são inválidas.
     */
    public static function isDataValida($texto) {
        if (!is_string($texto)) {
            return false;
        }
        $data = DateTime::createFromFormat("!" . self::FORMATO_DATA, $texto);
        return $data !== false && $data->format(self::FORMATO_DATA) === $texto;
    }

}
