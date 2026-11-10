<?php

namespace Utils;

use const DIR_ROOT;

/**
 * Grava os registros de erro da aplicação em arquivo, fora do acesso público.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class Log {

    const PASTA_PADRAO = "/logs";
    const ARQUIVO_ERRO = "/error_log.txt";
    const TAMANHO_MAXIMO = 5242880;

    /**
     * Registra a mensagem com data e hora; se houver exceção, acrescenta a mensagem, o arquivo e a linha dela.
     */
    public static function erro($mensagem, $ex = null) {
        $linha = DateUtils::currentDateTime() . " => " . $mensagem;
        if ($ex !== null) {
            $linha .= ": " . $ex->getMessage() . " (" . $ex->getFile() . ":" . $ex->getLine() . ")";
        }
        self::gravar(self::getDiretorio() . self::ARQUIVO_ERRO, $linha);
    }

    /**
     * Pasta dos logs: DIR_LOGS do config.php (em produção, fora da pasta atualizada pelo Git); sem ela, logs/ do site.
     */
    public static function getDiretorio() {
        if (defined("DIR_LOGS")) {
            return rtrim(constant("DIR_LOGS"), "/\\");
        }
        return DIR_ROOT . self::PASTA_PADRAO;
    }

    /**
     * Acrescenta a linha no fim do arquivo com trava (com rotação em 5 MB); se não conseguir, usa o log do próprio PHP.
     */
    private static function gravar($caminho, $linha) {
        $diretorio = dirname($caminho);
        if (!is_dir($diretorio)) {
            @mkdir($diretorio, 0750, true);
        }

        // Passou de 5 MB: o atual vira .1 (substituindo o anterior) e começa um novo.
        if (is_file($caminho) && filesize($caminho) > self::TAMANHO_MAXIMO) {
            @rename($caminho, $caminho . ".1");
        }

        $gravou = @file_put_contents($caminho, $linha . PHP_EOL, FILE_APPEND | LOCK_EX);
        if ($gravou === false) {
            error_log($linha);
        }
    }

}
