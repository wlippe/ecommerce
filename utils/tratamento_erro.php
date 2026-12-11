<?php

namespace Utils;

use ErrorException;

use const DIR_ROOT;
use const EXIBIR_ERROS;

/**
 * Captura erros e exceções não tratados: grava no Log e responde mensagem genérica ao usuário.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class TratamentoErro {

    const ERROS_FATAIS = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR;
    const VIEW_ERRO_INTERNO = "view/view_500.php";

    // Formulários nativos (POST): para onde voltar quando der erro; o link de redefinição não é repassado.
    const DESTINOS_FORMULARIO = [
        "/admin/login" => "/admin/login?erro=interno",
        "/admin/sair" => "/admin/login?erro=interno",
        "/admin/recuperar-senha" => "/admin/recuperar-senha?erro=interno",
        "/admin/redefinir-senha" => "/admin/recuperar-senha?erro=interno",
        "/conta/entrar" => "/conta/entrar?erro=interno",
        "/conta/sair" => "/conta/entrar?erro=interno",
        "/conta/cadastro" => "/conta/cadastro?erro=interno",
        "/conta/verificar" => "/conta/verificar?erro=interno",
        "/conta/confirmar-email" => "/conta/confirmar-email?erro=interno",
        "/conta/recuperar-senha" => "/conta/recuperar-senha?erro=interno",
        "/conta/redefinir-senha" => "/conta/recuperar-senha?erro=interno"
    ];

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
     * Exceção que ninguém capturou: grava no Log e responde 500.
     */
    public static function tratarExcecao($ex) {
        Log::erro("Exceção não tratada", $ex);
        self::responderErro();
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
        self::responderErro();
    }

    /**
     * Descarta a saída parcial e responde: JSON para quem espera JSON, formulário nativo volta à tela com
     * ?erro=interno, demais casos recebem a tela de erro (view_500.php) com o status informado.
     */
    public static function responderErro($status = HttpStatus::INTERNAL_SERVER_ERROR) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $request = new HttpRequest();
        if ($request->isEsperaJson()) {
            $response = new HttpResponse();
            $response->erro(HttpResponse::MENSAGEM_ERRO_INTERNO, $status);
            return;
        }

        if (headers_sent()) {
            echo HttpResponse::MENSAGEM_ERRO_INTERNO;
            return;
        }

        header_remove("Location");
        $caminho = $request->getCaminho();
        if ($request->isPost() && isset(self::DESTINOS_FORMULARIO[$caminho])) {
            header("Location: " . self::DESTINOS_FORMULARIO[$caminho], true, 302);
            return;
        }

        http_response_code($status);
        $arquivo = DIR_ROOT . "/" . self::VIEW_ERRO_INTERNO;
        if (is_file($arquivo)) {
            include $arquivo;
            return;
        }
        echo HttpResponse::MENSAGEM_ERRO_INTERNO;
    }

}
