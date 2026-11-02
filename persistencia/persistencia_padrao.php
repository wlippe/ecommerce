<?php

namespace Persistencia;

use Persistencia\Persistencia;
use Utils\Coluna;
use Utils\Query;
use Exception;

/**
 * Abstração de persistencias de dados no banco.
 * @author Walter Felipe Bachmann
 */
abstract class PersistenciaPadrao implements Persistencia {

    private $colunas = [];

    public function __construct() {
        $this->setRelacionamento();
    }

    /**
     * Retorna as colunas mapeadas.
     */
    protected function getColunas() {
        return $this->colunas;
    }

    /**
     * Adiciona uma nova coluna da tabela.
     */
    protected function addColuna($nomeBanco, $nomeModel = null) {
        $nomeModel = $nomeModel != null ? $nomeModel : $nomeBanco;
        $oColuna = new Coluna();
        $oColuna->setNomeBanco($nomeBanco);
        $oColuna->setNomeModel($nomeModel);
        $this->colunas[] = $oColuna;
        return $oColuna;
    }

    /**
     * Percorre as colunas e retorna as chaves primarias.
     * @return array 
     */
    private function getPrimaryKeys() {
        return array_filter($this->getColunas(), function($oColuna) {
            return $oColuna->isPrimaryKey();
        });
    }

    /**
     * Percorre os relacionamentos e retorna a coluna que é autoIncrement.
     */
    private function getColunaAutoIncrement() {
        $colunasAutoIncrement = array_filter($this->getColunas(), fn($coluna) => $coluna->isAutoIncrement());
        return current($colunasAutoIncrement);
    }

    /**
     * Retorna um modelo de dados através da busca pelo ID.
     * @deprecated
     */
    public function findById($id) {
        return $this->getModelByColumnValue('id', $id);
    }

    /**
     * Método a ser utilizado para inserir um modelo no banco de dados, 
     * de acordo com seu mapeamento.
     */
    public function insere($oModel) {
        $params = [];
        $columnNames = [];
        $columnValues = [];
        // Percorre as colunas e monta os arrays
        foreach ($this->getColunas() as $oColuna) {
            $nomeModel = $oColuna->getNomeModel();
            $getter = getGetter($nomeModel);
            if (!$oColuna->isAutoIncrement() && method_exists($oModel, $getter)) {
                $nomeBanco = $oColuna->getNomeBanco();
                $valor = $oModel->$getter();
                if ($valor !== null) {
                    $columnNames[] = $nomeBanco;
                    $columnValues[] = ":$nomeBanco";
                    $params[":$nomeBanco"] = $valor;
                } else if ($valor == null && $oColuna->isNotNull()) {
                    throw new Exception("O valor da propriedade $nomeModel não pode ser nulo.");
                }
            }
        }

        // monta as string paga gerar o SQL final
        $table = $this->getTable();
        $columnsString = implode(', ', $columnNames);
        $valuesString = implode(', ', $columnValues);
        $sql = "INSERT INTO $table ($columnsString) VALUES ($valuesString)";

        $oQuery = new Query();
        $conexao = $oQuery->executeInsert($sql, $params);

        if ($conexao != null) {
            // Obtem a ultima chave autoIncrement inserida
            $chaveAutoIncrement = $conexao->lastInsertId();
            $oColunaAutoIncrement = $this->getColunaAutoIncrement();
            if ($oColunaAutoIncrement) {
                $nomeModel = $oColunaAutoIncrement->getNomeModel();
                $setter = getSetter($nomeModel);
                // Seta a chave autoIncrement no modelo
                if (method_exists($oModel, $setter)) {
                   $oModel->$setter($chaveAutoIncrement);
                }
            }
        }
        // fecha a conexão existente.
        $conexao = null;
        // retorna o modelo
        return $oModel;
    }

    /**
     * Método a ser utilizado para alterar um modelo no banco de dados, de acordo com seu mapeamento.
     */
    public function altera($oModel) {
        $params = [];
        $setExpressions = [];
        $aConditions = [];

        foreach ($this->getColunas() as $oColuna) {
            $nomeBanco = $oColuna->getNomeBanco();
            $nomeModel = $oColuna->getNomeModel();
            $getter = getGetter($nomeModel);
            $valor = $oModel->$getter();

            if (!$oColuna->isPrimaryKey() && method_exists($oModel, $getter)) {
                if ($valor !== null) {
                    $setExpressions[] = "$nomeBanco = :$nomeModel";
                    $params[':' . $nomeModel] = $valor;
                } else if ($valor === null && !$oColuna->isNotNull()) {
                    // Define a coluna como NULL somente se não for obrigatório.
                    $setExpressions[] = "$nomeBanco = NULL";
                } else if ($valor === null && $oColuna->isNotNull()) {
                    throw new Exception("O valor da propriedade $nomeModel não pode ser nulo.");
                }
            } else if ($oColuna->isPrimaryKey()) {
                $aConditions[] = " $nomeBanco = :$nomeModel ";
                $params[":$nomeModel"] = $valor;
            }
        }

        if (empty($setExpressions)) {
            throw new Exception("Não há dados a serem atualizados.");
        }

        $table = $this->getTable();
        $setString = implode(', ', $setExpressions);
        $sConditions = implode(' AND ', $aConditions);
        $sql = "UPDATE $table SET $setString WHERE 1=1 AND $sConditions";

        $oQuery = new Query();

        return $oQuery->executeSql($sql, $params) !== null;
    }
    
    /**
     * Método para deletar um modelo do banco de dados com base na chave primária (id).
     */
    public function delete($oModel) {
        $table = $this->getTable();
        $aConditions = [];
        $params = [];
        foreach ($this->getPrimaryKeys() as $oColuna) {
            $nomeModel = $oColuna->getNomeModel();
            $nomeBanco = $oColuna->getNomeBanco();
            $getter = getGetter($nomeModel);
            // Verifica se o método existe no objeto $oModel
            if (!method_exists($oModel, $getter)) {
                throw new Exception("O objeto não possui o método $getter.");
            }
            $value = $oModel->$getter();
            // Verifica se o valor da chave primária não é nulo
            if ($oModel->$getter() === null) {
                throw new Exception("O valor da chave primária ($nomeModel) não pode ser nulo.");
            }
            $aConditions[] = " $nomeBanco = :$nomeModel ";
            $params[":$nomeModel"] = $value;
        }
        $sConditions = implode(' AND ', $aConditions);
        $sql = "DELETE FROM $table WHERE 1=1 AND $sConditions";
        $oQuery = new Query();
        return $oQuery->executeSql($sql, $params) !== null;
    }

    /**
     * Método a ser utilizado para buscar todas as informações do registro da tabela
     * de acordo com uma determinada condição, instância e seta o modelo.
     */
    protected function getModelByColumnValue($column, $value) {
        $table = $this->getTable();
        $modelClass = $this->getModelClass();

        $params = array(":$column" => $value);

        $sql = "SELECT * FROM $table WHERE $column = :$column";

        $oQuery = new Query();
        $result = $oQuery->fetch($sql, $params);

        if ($result !== null) {
            $model = new $modelClass();
            foreach ($this->getColunas() as $oColuna) {
                $nomeBanco = $oColuna->getNomeBanco();
                $nomeModel = $oColuna->getNomeModel();
                $setter = getSetter($nomeModel);
                if (method_exists($model, $setter) && isset($result[$nomeBanco])) {
                    $model->$setter($result[$nomeBanco]);
                }
            }
            return $model;
        }
        return null;
    }

    /**
     * Método para buscar todos os registros da tabela e retornar um array de modelos.
     */
    public function getAllModels() {
        $table = $this->getTable();
        $modelClass = $this->getModelClass();
        $sql = "SELECT * FROM $table";
        $oQuery = new Query();
        $results = $oQuery->fetchAll($sql);
        $models = [];
        if ($results) {
            foreach ($results as $result) {
                $model = new $modelClass();
                foreach ($this->getColunas() as $oColuna) {
                    $nomeBanco = $oColuna->getNomeBanco();
                    $nomeModel = $oColuna->getNomeModel();
                    $setter = getSetter($nomeModel);
                    if (method_exists($model, $setter) && isset($result[$nomeBanco])) {
                        $model->$setter($result[$nomeBanco]);
                    }
                }
                $models[] = $model;
            }
        }
        return $models;
    }

    /**
     * Método para buscar todos os registros da tabela e retornar um array de modelos
     * de acordo com o sql e parâmetros informados.
     */
    public function getModelsBySql(string $sql, array $params) {
        $modelClass = $this->getModelClass();
        $oQuery = new Query();
        $results = $oQuery->fetchAll($sql, $params);
        $models = [];
        if ($results) {
            foreach ($results as $result) {
                $model = new $modelClass();
                foreach ($this->getColunas() as $oColuna) {
                    $nomeBanco = $oColuna->getNomeBanco();
                    $nomeModel = $oColuna->getNomeModel();
                    $setter = getSetter($nomeModel);
                    if (method_exists($model, $setter) && isset($result[$nomeBanco])) {
                        $model->$setter($result[$nomeBanco]);
                    }
                }
                $models[] = $model;
            }
        }
        return $models;
    }

}
