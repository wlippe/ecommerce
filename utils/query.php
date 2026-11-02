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

    /**
     * Executa o sql retornando true se executou corretamente ou false se ocorreu algum erro.
     */
    public function executeSql($sql, $parametros = []) {
        try {
            $this->execute($sql, $parametros);
            return true;
        } catch (PDOException $ex) {
            Log::erro("Erro ao executar SQL", $ex);
            return false;
        }
    }

    /**
     * Executa a consulta e retorna o primeiro registro, ou null se não encontrou ou deu erro.
     */
    public function fetch($sql, $parametros = []) {
        try {
            $stmt = $this->execute($sql, $parametros);
            $linha = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($linha !== false) {
                return $linha;
            }
        } catch (PDOException $ex) {
            Log::erro("Erro ao consultar registro", $ex);
        }
        return null;
    }

    /**
     * Executa a consulta e retorna todos os registros, ou null se não encontrou ou deu erro.
     */
    public function fetchAll($sql, $parametros = []) {
        try {
            $stmt = $this->execute($sql, $parametros);
            $linhas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (!empty($linhas)) {
                return $linhas;
            }
        } catch (PDOException $ex) {
            Log::erro("Erro ao consultar registros", $ex);
        }
        return null;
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
            Log::erro("Erro ao inserir registro", $ex);
            return null;
        }
    }

    /**
     * Prepara e executa o SQL na conexão da requisição, devolvendo o statement.
     */
    private function execute($sql, $parametros = []) {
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
