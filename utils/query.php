<?php

namespace Utils;

use Utils\Conexao;

/**
 * Classe responsável por executar SQLs no banco de dados.
 * @author Walter Felipe Bachmann
 */
class Query {

    /**
     * Executa o sql retornando TRUE se executou corretamente ou FALSE se ocorreu algum erro.
     */
    public function executeSql($sql, $params = []) {
        try {
            return $this->execute($sql, $params) !== null;
        } catch (\PDOException $ex) {
            Conexao::logError($ex);
            return false;
        }
    }

    /**
     * Executa uma consulta SQL no banco de dados e retorna um único registro.
     */
    public function fetch($sql, $params = []) {
        try {
            $stmt = $this->execute($sql, $params);
            if ($stmt !== null) {
                $result = $stmt->fetch(\PDO::FETCH_ASSOC);
                if ($result !== false && $result !== null) {
                    return $result;
                }
            }
        } catch (\PDOException $ex) {
            Conexao::logError($ex);
        }
        return null;
    }

    /**
     * Executa uma consulta SQL no banco de dados e retorna todos os registros encontrados.
     */
    public function fetchAll($sql, $params = []) {
        try {
            $stmt = $this->execute($sql, $params);
            if ($stmt !== null) {
                $results = $stmt->fetchAll(\PDO::FETCH_ASSOC);
                if (!empty($results)) {
                    return $results;
                }
            }
        } catch (\PDOException $ex) {
            Conexao::logError($ex);
        }
        return null;
    }

    /**
     * Executa uma consulta SQL no banco de dados.
     */
    private function execute($sql, $params = []) {
        // obtem uma nova conexão.
        $conexao = Conexao::get();
        // prepara o sql a ser executado.
        $stmt = $conexao->prepare($sql);
        // faz o bind dos parametros, se houver.
        if (is_array($params) && !empty($params)) {
            $stmt = $this->bindParams($stmt, $params);
        }
        // executa o sql no banco.
        $stmt->execute();
        // obtém o número de linhas afetadas
        $rowCount = $stmt->rowCount();
        // fecha a conexão existente.
        Conexao::close();
        // retorna o resultado.
        if ($rowCount > 0) {
            return $stmt;
        }
        return null;
    }

    /**
     * Executa um SQL de inserção no banco de dados.
     */
    public function executeInsert($sql, $params = []) {
        try {
            // obtem uma nova conexão.
            $conexao = Conexao::get();
            // prepara o sql a ser executado.
            $stmt = $conexao->prepare($sql);
            // faz o bind dos parametros, se houver.
            if (is_array($params) && !empty($params)) {
                $stmt = $this->bindParams($stmt, $params);
            }
            // executa o sql no banco.
            $stmt->execute();
            // retorna o objeto PDO.
            return $conexao;
        } catch (\PDOException $e) {
            // Trate os erros aqui, se necessário.
            echo "Erro ao executar consulta: " . $e->getMessage();
        }
    }

    /**
     * Associa os valores dos parâmetros aos placeholders no prepared statement.
     */
    private function bindParams($stmt, $params) {
        foreach ($params as $param => $value) {
            $stmt->bindValue($param, $value);
        }
        return $stmt;
    }

}
