<?php

namespace Utils;

use const DIR_ROOT;
use const TIMEZONE;

/**
 * Configuração do ambiente da requisição (buffer de saída e fuso horário) e regra do servidor embutido do PHP.
 * @author Walter Felipe Bachmann
 * @since 03/11/2026
 */
class Ambiente {

    const PASTA_PUBLICA = "/public";

    /**
     * Liga o buffer de saída (o TratamentoErro descarta a saída parcial em caso de erro) e define o fuso do config.php.
     */
    public static function configurar() {
        ob_start();
        date_default_timezone_set(TIMEZONE);
    }

    /**
     * No servidor embutido (php -S localhost:8080 index.php), indica se a URL é um arquivo de public/ que pode ser
     * servido direto, como o .htaccess faz no Apache. Arquivos .php e de fora de public/ nunca são servidos.
     */
    public static function isArquivoPublico() {
        if (PHP_SAPI !== "cli-server") {
            return false;
        }

        $caminhoUrl = parse_url((string) $_SERVER["REQUEST_URI"], PHP_URL_PATH);
        if (!is_string($caminhoUrl)) {
            return false;
        }

        $pastaPublica = realpath(DIR_ROOT . self::PASTA_PUBLICA);
        $arquivo = realpath(DIR_ROOT . rawurldecode($caminhoUrl));
        if ($pastaPublica === false || $arquivo === false || !is_file($arquivo)) {
            return false;
        }
        if (!str_starts_with($arquivo, $pastaPublica . DIRECTORY_SEPARATOR)) {
            return false;
        }
        return strtolower(pathinfo($arquivo, PATHINFO_EXTENSION)) !== "php";
    }

}
