<?php

namespace Utils;

/**
 * Classe de funções úteis referente as datas.
 * @author Walter Felipe Bachmann
 */
class DateUtils {

    public static function currentDate() {
        return date("Y-m-d");
    }

    public static function currentTime() {
        return date("H:i:s");
    }

    public static function currentDateTime() {
        return date("Y-m-d H:i:s");
    }

}
