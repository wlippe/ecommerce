<?php

namespace Utils;

use PDO;
use PDOException;

/**
 * Executa SQLs parametrizados no banco de dados, registrando os erros no Log.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class Query {

    const CODIGO_DUPLICIDADE = 1062;
    const CODIGO_DEADLOCK = 1213;
    const SQLSTATE_DEADLOCK = "40001";

    private $erro = false;
    private $duplicidade = false;

    /**
     * Indica se o último SQL desta instância deu erro: separa "não encontrado" (null sem erro) de falha no banco.
     */
    public function isErro() {
        return $this->erro;
    }

    /**
     * Indica se o último SQL desta instância bateu numa chave única (código 1062 do MySQL): regra violada, não falha.
     */
    public function isDuplicidade() {
        return $this->duplicidade;
    }

    /**
     * Executa o sql retornando true se executou corretamente ou false se ocorreu algum erro.
     */
    public function executeSql($sql, $parametros = []) {
        try {
            $this->execute($sql, $parametros);
            return true;
        } catch (PDOException $ex) {
            $this->registrarErro("Erro ao executar SQL", $ex);
            return false;
        }
    }

    /**
     * Executa um UPDATE/DELETE e retorna quantas linhas o WHERE encontrou, ou null se ocorreu algum erro.
     */
    public function executeUpdate($sql, $parametros = []) {
        try {
            $stmt = $this->execute($sql, $parametros);
            return $stmt->rowCount();
        } catch (PDOException $ex) {
            $this->registrarErro("Erro ao alterar registros", $ex);
            return null;
        }
    }

    /**
     * Executa a consulta e retorna o primeiro registro, ou null se não encontrou ou deu erro (ver isErro).
     */
    public function fetch($sql, $parametros = []) {
        try {
            $stmt = $this->execute($sql, $parametros);
            $linha = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($linha !== false) {
                return $linha;
            }
        } catch (PDOException $ex) {
            $this->registrarErro("Erro ao consultar registro", $ex);
        }
        return null;
    }

    /**
     * Executa a consulta e retorna todos os registros ([] se não encontrou), ou null se deu erro.
     */
    public function fetchAll($sql, $parametros = []) {
        try {
            $stmt = $this->execute($sql, $parametros);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $ex) {
            $this->registrarErro("Erro ao consultar registros", $ex);
            return null;
        }
    }

    /**
     * Executa um SQL de inserção e retorna o id gerado, ou null se ocorreu algum erro.
     */
    public function executeInsert($sql, $parametros = []) {
        try {
            $this->execute($sql, $parametros);
            $conexao = Conexao::get();
            return $conexao->lastInsertId();
        } catch (PDOException $ex) {
            $this->registrarErro("Erro ao inserir registro", $ex);
            return null;
        }
    }

    /** Marca o erro, detecta chave duplicada e deadlock e grava no Log. */
    private function registrarErro($mensagem, $ex) {
        $this->erro = true;
        $this->duplicidade = is_array($ex->errorInfo) && isset($ex->errorInfo[1]) && (int) $ex->errorInfo[1] === self::CODIGO_DUPLICIDADE;
        // Deadlock: o MySQL já desfez a transação inteira; quem a abriu decide se repete (Conexao::isDeadlock).
        if ($ex->getCode() === self::SQLSTATE_DEADLOCK || (is_array($ex->errorInfo) && isset($ex->errorInfo[1]) && (int) $ex->errorInfo[1] === self::CODIGO_DEADLOCK)) {
            Conexao::registrarDeadlock();
        }
        Log::erro($mensagem, $ex);
    }

    /**
     * Prepara e executa o SQL na conexão da requisição, devolvendo o statement.
     */
    private function execute($sql, $parametros = []) {
        $this->erro = false;
        $this->duplicidade = false;
        $conexao = Conexao::get();
        $stmt = $conexao->prepare($sql);
        if (is_array($parametros)) {
            $this->bindParametros($stmt, $parametros);
        }
        $stmt->execute();
        return $stmt;
    }

    /**
     * Associa os valores aos placeholders, com o tipo PDO correspondente ao tipo do valor.
     */
    private function bindParametros($stmt, $parametros) {
        foreach ($parametros as $parametro => $valor) {
            $stmt->bindValue($parametro, $valor, $this->getTipoPdo($valor));
        }
    }

    /**
     * Converte o tipo do valor PHP para a constante PDO::PARAM_* usada no bind.
     */
    private function getTipoPdo($valor) {
        if ($valor === null) {
            return PDO::PARAM_NULL;
        }
        if (is_bool($valor)) {
            return PDO::PARAM_BOOL;
        }
        if (is_int($valor)) {
            return PDO::PARAM_INT;
        }
        return PDO::PARAM_STR;
    }

}
