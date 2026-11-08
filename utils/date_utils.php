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
