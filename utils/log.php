<?php

namespace Utils;

use PDOException;
use const DIR_ROOT;

/**
 * Grava os registros de erro da aplicação em arquivo, na pasta de logs do ambiente (bloqueada para acesso direto).
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class Log {

    const ARQUIVO_ERRO = "/error_log.txt";
    const TAMANHO_MAXIMO = 5242880;

    /**
     * Registra a mensagem com data e hora; se houver exceção, acrescenta a mensagem, o arquivo e a linha dela.
     */
    public static function erro($mensagem, $ex = null) {
        $linha = DateUtils::currentDateTime() . " => " . $mensagem;
        if ($ex !== null) {
            $linha .= ": " . self::descrever($ex) . " (" . $ex->getFile() . ":" . $ex->getLine() . ")";
        }
        self::gravar(DIR_ROOT . Ambiente::getPastaLogs() . self::ARQUIVO_ERRO, $linha);
    }

    /**
     * Troca e-mails e sequências longas de dígitos (CEP, CPF, telefone) por *** antes de gravar um texto externo.
     */
    public static function mascarar($texto) {
        $texto = preg_replace("/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+/", "***", (string) $texto);
        return preg_replace("/\d[\d.\-\/ ]{6,}\d/", "***", $texto);
    }

    /**
     * Mensagem da exceção sem valores do usuário: o MySQL ecoa o valor em duplicidade (1062) e em valor recusado.
     */
    private static function descrever($ex) {
        $codigo = 0;
        if ($ex instanceof PDOException && is_array($ex->errorInfo) && isset($ex->errorInfo[1])) {
            $codigo = (int) $ex->errorInfo[1];
        }
        if ($codigo === 1062) {
            $chave = "";
            if (preg_match("/for key '([^']+)'/", $ex->getMessage(), $partes)) {
                $chave = $partes[1];
            }
            return "SQL 1062 (chave única duplicada) na chave " . $chave;
        }
        if (in_array($codigo, [1264, 1265, 1292, 1366, 1411], true)) {
            return "SQL " . $codigo . " (valor recusado pela coluna)";
        }
        return self::mascarar($ex->getMessage());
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
