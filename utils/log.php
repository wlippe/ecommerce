<?php

namespace Utils;

use const DIR_ROOT;

/**
 * Grava os registros de erro da aplicação em arquivo, fora do acesso público.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class Log {

    const ARQUIVO_ERRO = "/logs/error_log.txt";

    /**
     * Registra a mensagem com data e hora; se houver exceção, acrescenta a mensagem, o arquivo e a linha dela.
     */
    public static function erro($mensagem, $ex = null) {
        $linha = DateUtils::currentDateTime() . " => " . $mensagem;
        if ($ex !== null) {
            $linha .= ": " . $ex->getMessage() . " (" . $ex->getFile() . ":" . $ex->getLine() . ")";
        }
        self::gravar(DIR_ROOT . self::ARQUIVO_ERRO, $linha);
    }

    /**
     * Acrescenta a linha no fim do arquivo com trava; se não conseguir, usa o log do próprio PHP.
     */
    private static function gravar($caminho, $linha) {
        $diretorio = dirname($caminho);
        if (!is_dir($diretorio)) {
            @mkdir($diretorio, 0750, true);
        }

        $gravou = @file_put_contents($caminho, $linha . PHP_EOL, FILE_APPEND | LOCK_EX);
        if ($gravou === false) {
            error_log($linha);
        }
    }

}
