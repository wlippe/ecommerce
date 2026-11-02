<?php

namespace Utils;

/**
 * Funções úteis referentes a datas, no formato usado pelo banco de dados.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class DateUtils {

    const FORMATO_DATA = "Y-m-d";
    const FORMATO_HORA = "H:i:s";
    const FORMATO_DATA_HORA = "Y-m-d H:i:s";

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

}
