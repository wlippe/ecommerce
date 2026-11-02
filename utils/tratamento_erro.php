<?php

namespace Utils;

use ErrorException;

use const EXIBIR_ERROS;

/**
 * Captura erros e exceções não tratados: grava no Log e responde mensagem genérica ao usuário.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class TratamentoErro {

    const ERROS_FATAIS = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR;

    /**
     * Registra os tratadores no PHP; a exibição na tela depende de EXIBIR_ERROS no config.php.
     */
    public static function registrar() {
        error_reporting(E_ALL);
        if (EXIBIR_ERROS) {
            ini_set("display_errors", "1");
        } else {
            ini_set("display_errors", "0");
        }

        set_error_handler(self::tratarErro(...));
        set_exception_handler(self::tratarExcecao(...));
        register_shutdown_function(self::tratarErroFatal(...));
    }

    /**
     * Grava avisos e erros do PHP no Log; respeita o operador @. Devolve false para o PHP seguir o tratamento padrão.
     */
    public static function tratarErro($nivel, $mensagem, $arquivo, $linha) {
        if (!(error_reporting() & $nivel)) {
            return false;
        }
        Log::erro("Erro do PHP", new ErrorException($mensagem, 0, $nivel, $arquivo, $linha));
        return false;
    }

    /**
     * Exceção que ninguém capturou: grava no Log e responde 500 (JSON nas rotas /api).
     */
    public static function tratarExcecao($ex) {
        Log::erro("Exceção não tratada", $ex);
        self::responderErroInterno();
    }

    /**
     * Erro fatal não passa pelo set_error_handler; é recuperado aqui no fim da execução.
     */
    public static function tratarErroFatal() {
        $erro = error_get_last();
        if ($erro === null || !($erro["type"] & self::ERROS_FATAIS)) {
            return;
        }
        Log::erro("Erro fatal", new ErrorException($erro["message"], 0, $erro["type"], $erro["file"], $erro["line"]));
        self::responderErroInterno();
    }

    private static function responderErroInterno() {
        $request = new HttpRequest();
        if ($request->isApi()) {
            $response = new HttpResponse();
            $response->erro(HttpResponse::MENSAGEM_ERRO_INTERNO, HttpStatus::INTERNAL_SERVER_ERROR);
            return;
        }

        if (!headers_sent()) {
            http_response_code(HttpStatus::INTERNAL_SERVER_ERROR);
        }
        echo HttpResponse::MENSAGEM_ERRO_INTERNO;
    }

}
