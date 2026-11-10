<?php

namespace Utils;

use const DIR_ROOT;
use const PASTA_LOGS_DESENVOLVIMENTO;
use const PASTA_LOGS_PRODUCAO;
use const PASTA_UPLOADS_DESENVOLVIMENTO;
use const PASTA_UPLOADS_PRODUCAO;
use const PRODUCAO;
use const TIMEZONE;

/**
 * Configuração do ambiente da requisição (buffer de saída e fuso horário) e regra do servidor embutido do PHP.
 * @author Walter Felipe Bachmann
 * @since 03/11/2026
 */
class Ambiente {

    const PASTA_PUBLICA = "/public";
    // Mesma lista do .htaccess: só estes tipos de public/ são servidos direto.
    const EXTENSOES_PUBLICAS = ["css", "js", "html", "svg", "png", "jpg", "jpeg", "webp", "gif", "ico", "woff", "woff2"];

    /**
     * Liga o buffer de saída (o TratamentoErro descarta a saída parcial em caso de erro) e define o fuso do config.php.
     */
    public static function configurar() {
        ob_start();
        date_default_timezone_set(TIMEZONE);
    }

    /**
     * Indica se o site roda no servidor de produção (PRODUCAO do config.php).
     */
    public static function isProducao() {
        return PRODUCAO === true;
    }

    /**
     * Pasta das imagens enviadas do ambiente atual, a partir da raiz do site; também é o endereço público delas.
     */
    public static function getPastaUploads() {
        if (self::isProducao()) {
            return PASTA_UPLOADS_PRODUCAO;
        }
        return PASTA_UPLOADS_DESENVOLVIMENTO;
    }

    /**
     * Pasta dos logs de erro do ambiente atual, a partir da raiz do site.
     */
    public static function getPastaLogs() {
        if (self::isProducao()) {
            return PASTA_LOGS_PRODUCAO;
        }
        return PASTA_LOGS_DESENVOLVIMENTO;
    }

    /**
     * Entrega ao navegador a resposta já montada e deixa o script continuar (PHP-FPM). Em outros servidores não faz nada,
     * e o restante roda antes da resposta sair.
     */
    public static function encerrarResposta() {
        if (!function_exists("fastcgi_finish_request")) {
            return;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        fastcgi_finish_request();
    }

    /**
     * No servidor embutido (php -S localhost:8080 index.php), indica se a URL é um arquivo de public/ que pode ser
     * servido direto, como o .htaccess faz no Apache. Só as EXTENSOES_PUBLICAS e só de dentro de public/.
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
        return in_array(strtolower(pathinfo($arquivo, PATHINFO_EXTENSION)), self::EXTENSOES_PUBLICAS, true);
    }

}
