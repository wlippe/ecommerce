<?php

/**
 * Ponto de entrada único da aplicação: configura o ambiente e processa a rota pedida.
 * @author Walter Felipe Bachmann
 * @since 27/10/2026
 */

use Utils\Sessao;
use Utils\TratamentoErro;

// Servidor embutido (php -S localhost:8080 index.php): serve direto só os arquivos de public/, como o .htaccess no Apache.
if (PHP_SAPI === "cli-server") {
    $caminhoUrl = parse_url((string) $_SERVER["REQUEST_URI"], PHP_URL_PATH);
    $pastaPublica = realpath(__DIR__ . "/public");
    $arquivoUrl = false;
    if (is_string($caminhoUrl)) {
        $arquivoUrl = realpath(__DIR__ . rawurldecode($caminhoUrl));
    }
    if ($arquivoUrl !== false && is_file($arquivoUrl) && str_starts_with($arquivoUrl, $pastaPublica . DIRECTORY_SEPARATOR)
            && strtolower(pathinfo($arquivoUrl, PATHINFO_EXTENSION)) !== "php") {
        return false;
    }
}

// Buffer de saída: em caso de erro, o TratamentoErro descarta a saída parcial e responde do zero.
ob_start();

require_once __DIR__ . "/config.php";
require_once __DIR__ . "/autoloader.php";

date_default_timezone_set(TIMEZONE);
Autoloader::registrar();
TratamentoErro::registrar();
Sessao::retomar();

require_once __DIR__ . "/web.php";
