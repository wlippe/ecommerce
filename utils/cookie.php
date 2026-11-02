<?php

namespace Utils;

/**
 * Leitura e gravação de cookies sempre com httponly, samesite=Lax e secure quando a conexão é HTTPS.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class Cookie {

    /**
     * Valor do cookie enviado pelo navegador, ou null.
     */
    public static function get($nome) {
        if (!isset($_COOKIE[$nome]) || !is_string($_COOKIE[$nome])) {
            return null;
        }
        return $_COOKIE[$nome];
    }

    /**
     * Grava o cookie por $segundos (0 = até fechar o navegador). Retorna false se já houve saída.
     */
    public static function set($nome, $valor, $segundos) {
        if (headers_sent()) {
            Log::erro("Cookie $nome não gravado: a resposta já foi enviada.");
            return false;
        }

        $expira = 0;
        if ($segundos !== 0) {
            $expira = time() + $segundos;
        }
        $request = new HttpRequest();
        return setcookie($nome, (string) $valor, [
            "expires" => $expira,
            "path" => "/",
            "secure" => $request->isHttps(),
            "httponly" => true,
            "samesite" => "Lax"
        ]);
    }

    /**
     * Apaga o cookie no navegador e na requisição atual.
     */
    public static function remover($nome) {
        unset($_COOKIE[$nome]);
        return self::set($nome, "", -3600);
    }

}
