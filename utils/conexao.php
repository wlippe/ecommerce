<?php

namespace Utils;

use PDO;
use PDOException;

use const DB_DATABASE;
use const DB_HOST;
use const DB_PASSWORD;
use const DB_PORT;
use const DB_USER;

/**
 * Mantém uma única conexão PDO com o banco de dados por requisição.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class Conexao {

    private static $conexao = null;
    private static $deadlock = false;

    /**
     * Retorna a conexão aberta, criando-a na primeira chamada. Lança PDOException se falhar.
     */
    public static function get() {
        if (self::$conexao === null) {
            $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_DATABASE . ";charset=utf8mb4";
            $opcoes = [
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false
            ];
            // rowCount() do UPDATE conta as linhas encontradas, mesmo sem mudança de valor (Query::executeUpdate).
            // No PHP 8.4+ a constante fica em Pdo\Mysql; a antiga, do PDO, foi descontinuada no 8.5.
            if (class_exists("Pdo\\Mysql")) {
                $opcoes[constant("Pdo\\Mysql::ATTR_FOUND_ROWS")] = true;
            } else {
                $opcoes[constant("PDO::MYSQL_ATTR_FOUND_ROWS")] = true;
            }
            self::$conexao = new PDO($dsn, DB_USER, DB_PASSWORD, $opcoes);
            // NOW() e CURRENT_TIMESTAMP do banco no mesmo fuso do PHP (TIMEZONE), para comparar datas dos dois lados.
            $stmt = self::$conexao->prepare("SET time_zone = :fuso");
            $stmt->execute([":fuso" => date("P")]);
        }
        return self::$conexao;
    }

    /**
     * Inicia uma transação na conexão da requisição. Retorna false se não conseguiu iniciar.
     */
    public static function iniciarTransacao() {
        self::$deadlock = false;
        try {
            $conexao = self::get();
            if ($conexao->inTransaction()) {
                return false;
            }
            return $conexao->beginTransaction();
        } catch (PDOException $ex) {
            Log::erro("Erro ao iniciar transação", $ex);
            return false;
        }
    }

    /**
     * Grava definitivamente tudo o que foi executado desde o início da transação.
     */
    public static function confirmarTransacao() {
        try {
            if (!self::isTransacaoAtiva()) {
                return false;
            }
            return self::$conexao->commit();
        } catch (PDOException $ex) {
            Log::erro("Erro ao confirmar transação", $ex);
            return false;
        }
    }

    /**
     * Desfaz tudo o que foi executado desde o início da transação.
     */
    public static function desfazerTransacao() {
        try {
            if (!self::isTransacaoAtiva()) {
                return false;
            }
            return self::$conexao->rollBack();
        } catch (PDOException $ex) {
            Log::erro("Erro ao desfazer transação", $ex);
            return false;
        }
    }

    /**
     * Marca que um SQL da transação atual caiu em deadlock (chamado pelo Query).
     */
    public static function registrarDeadlock() {
        self::$deadlock = true;
    }

    /**
     * Indica se a transação atual (desde o último iniciarTransacao) caiu em deadlock: o banco já a desfez e ela pode ser repetida.
     */
    public static function isDeadlock() {
        return self::$deadlock;
    }

    /**
     * Verifica se há uma transação aberta, sem abrir conexão nova.
     */
    public static function isTransacaoAtiva() {
        if (self::$conexao === null) {
            return false;
        }
        return self::$conexao->inTransaction();
    }

    /**
     * Descarta a conexão atual; a próxima chamada a get() abre uma nova.
     * Transação ainda aberta é desfeita para não deixar dados pela metade.
     */
    public static function close() {
        self::desfazerTransacao();
        self::$conexao = null;
    }

}
