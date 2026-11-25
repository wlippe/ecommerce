<?php

namespace Utils;

use const DIR_ROOT;
use const FORCAR_HTTPS;
use const PASTA_LOGS_DESENVOLVIMENTO;
use const PASTA_LOGS_PRODUCAO;
use const PASTA_UPLOADS_DESENVOLVIMENTO;
use const PASTA_UPLOADS_PRODUCAO;
use const PRODUCAO;
use const TIMEZONE;
use const URL_SITE;

/**
 * Configuração do ambiente da requisição (buffer de saída, fuso horário, cabeçalhos de segurança e HTTPS obrigatório)
 * e regra do servidor embutido do PHP.
 * @author Walter Felipe Bachmann
 * @since 03/11/2026
 */
class Ambiente {

    const PASTA_PUBLICA = "/public";
    // Mesma lista do .htaccess: só estes tipos de public/ são servidos direto.
    const EXTENSOES_PUBLICAS = ["css", "js", "html", "svg", "png", "jpg", "jpeg", "webp", "gif", "ico", "woff", "woff2"];

    // Mesmos valores do .htaccess (que só os aplica aos arquivos estáticos de public/).
    // Scripts só do próprio site, sem inline e sem eval; estilos inline ficam por causa do Angular/Bootstrap.
    // Externo só o Google Fonts; font-src data: é a fonte do Bootstrap Icons, embutida no CSS.
    const CABECALHOS_SEGURANCA = [
        "X-Content-Type-Options" => "nosniff",
        "X-Frame-Options" => "DENY",
        "Referrer-Policy" => "strict-origin-when-cross-origin",
        "Content-Security-Policy" => "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' data: https://fonts.gstatic.com; img-src 'self' data: blob:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'"
    ];
    // HTTPS por 1 ano; só é enviado em conexão HTTPS.
    const HSTS = "max-age=31536000";
    const PREFIXO_HTTPS = "https://";

    /**
     * Liga o buffer de saída (o TratamentoErro descarta a saída parcial em caso de erro), define o fuso do config.php
     * e envia os cabeçalhos de segurança, que valem para toda resposta do PHP (telas, JSON, erros e redirecionamentos).
     */
    public static function configurar() {
        ob_start();
        date_default_timezone_set(TIMEZONE);
        self::enviarCabecalhos();
    }

    /**
     * Envia os cabeçalhos de segurança (header() substitui o de mesmo nome, então não duplica) e o HSTS em HTTPS.
     */
    private static function enviarCabecalhos() {
        if (headers_sent()) {
            return;
        }
        foreach (self::CABECALHOS_SEGURANCA as $nome => $valor) {
            header($nome . ": " . $valor);
        }
        $request = new HttpRequest();
        if ($request->isHttps()) {
            header("Strict-Transport-Security: " . self::HSTS);
        }
    }

    /**
     * Com FORCAR_HTTPS no config.php, responde 301 para a mesma URL em HTTPS e devolve true (o index.php encerra).
     * O endereço vem do URL_SITE, nunca do Host da requisição; sem a constante (config antigo), nada muda.
     */
    public static function redirecionarHttps() {
        if (!defined("FORCAR_HTTPS") || FORCAR_HTTPS !== true) {
            return false;
        }
        $request = new HttpRequest();
        if ($request->isHttps()) {
            return false;
        }
        if (!str_starts_with(URL_SITE, self::PREFIXO_HTTPS)) {
            Log::erro("FORCAR_HTTPS ligado, mas o URL_SITE do config.php não começa com https://: nada foi redirecionado.");
            return false;
        }

        header("Location: " . rtrim(URL_SITE, "/") . $request->getCaminhoComQuery(), true, 301);
        return true;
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
        // PHP-FPM usa fastcgi_finish_request; LiteSpeed (Hostinger) usa litespeed_finish_request
        $fpm = function_exists("fastcgi_finish_request");
        if (!$fpm && !function_exists("litespeed_finish_request")) {
            return;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        if ($fpm) {
            fastcgi_finish_request();
        } else {
            litespeed_finish_request();
        }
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
