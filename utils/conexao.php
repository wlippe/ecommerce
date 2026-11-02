<?php

namespace Utils;

use PDO;
use PDOException;
use Utils\DateUtils;

use const DB_DATABASE;
use const DB_HOST;
use const DB_PASSWORD;
use const DB_PORT;
use const DB_USER;

/**
 * Classe responsável por estabelecer a conexão com o banco de dados.
 * @author Walter Felipe Bachmann
 */
class Conexao {

    private static $conexao;

    /**
     * Obtém uma instância da conexão com o banco de dados PDO.
     */
    public static function get() {
        if (!isset(self::$conexao)) {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_DATABASE . ";port=" . DB_PORT;
            $options = [
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false
            ];

            try {
                self::$conexao = new PDO($dsn, DB_USER, DB_PASSWORD, $options);
            } catch (PDOException $ex) {
                self::logError($ex);
            }
        }

        return self::$conexao;
    }

    /**
     * Fecha a conexão com o banco de dados limpando a variável local.
     */
    public static function close() {
        self::$conexao = null;
    }

    /**
     * Registrar o erro em um arquivo de log.
     */
    public static function logError(\PDOException $ex) {
        $dataHoraAtual = DateUtils::currentDateTime();
        $errorMessage = " => Falha na conexão com o banco de dados: " . $ex->getMessage();
        self::gravaLog(DIR_ROOT . "error_log.txt", $dataHoraAtual . $errorMessage);
    }

    /**
     * Grava um log de erro em um arquivo, preservando o conteúdo do arquivo.
     */
    public static function gravaLog($caminho, $log) {
        $conteudoAtual = "";
        if (file_exists($caminho)) {
            // Obtém o conteúdo atual do arquivo
            $conteudoAtual = file_get_contents($caminho);
        }
        // Adiciona uma quebra de linha no conteúdo atual (se já não houver uma no final)
        if (!empty($conteudoAtual) && substr($conteudoAtual, -1) !== PHP_EOL) {
            $conteudoAtual .= PHP_EOL;
        }
        // Adiciona o novo conteúdo
        $conteudoAtual .= $log;
        // Escreve o conteúdo atualizado de volta no arquivo
        file_put_contents($caminho, $conteudoAtual);
    }

}
