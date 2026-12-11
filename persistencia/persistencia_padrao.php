<?php

namespace Persistencia;

use Utils\Coluna;
use Utils\Log;
use Utils\Query;
use Exception;

/**
 * Persistência genérica: monta o CRUD a partir do mapeamento de colunas de cada tabela.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
abstract class PersistenciaPadrao implements Persistencia {

    private $colunas = [];
    private $erro = false;
    private $duplicidade = false;

    /** Monta o mapeamento de colunas da persistência concreta. */
    public function __construct() {
        $this->setRelacionamento();
    }

    /**
     * Indica se a última consulta (getById, getBy..., getModelsBySql) deu erro no banco, e não "não encontrado".
     */
    public function isErro() {
        return $this->erro;
    }

    /**
     * Indica se o último insere/altera foi recusado por chave única (ex.: nome ou SKU gravado por outra requisição).
     */
    public function isDuplicidade() {
        return $this->duplicidade;
    }

    /**
     * Retorna as colunas mapeadas.
     */
    protected function getColunas() {
        return $this->colunas;
    }

    /**
     * Mapeia uma coluna da tabela, com o nome da propriedade do modelo quando for diferente.
     */
    protected function addColuna($nomeBanco, $nomeModel = null) {
        if ($nomeModel === null) {
            $nomeModel = $nomeBanco;
        }

        $coluna = new Coluna();
        $coluna->setNomeBanco($nomeBanco);
        $coluna->setNomeModel($nomeModel);
        $this->colunas[] = $coluna;
        return $coluna;
    }

    /**
     * Retorna as colunas que são chave primária.
     */
    private function getPrimaryKeys() {
        $primaryKeys = [];
        foreach ($this->colunas as $coluna) {
            if ($coluna->isPrimaryKey()) {
                $primaryKeys[] = $coluna;
            }
        }
        return $primaryKeys;
    }

    /**
     * Retorna as chaves primárias, lançando exceção se a tabela não tiver nenhuma mapeada.
     */
    private function getPrimaryKeysObrigatorias() {
        $primaryKeys = $this->getPrimaryKeys();
        if (empty($primaryKeys)) {
            throw new Exception("A tabela " . $this->getTable() . " não possui chave primária mapeada.");
        }
        return $primaryKeys;
    }

    /**
     * Monta a ordenação padrão pelas chaves primárias: "id" ou "id, ...".
     */
    private function getOrdemPrimaryKeys() {
        $nomes = [];
        foreach ($this->getPrimaryKeysObrigatorias() as $coluna) {
            $nomes[] = $coluna->getNomeBanco();
        }
        return implode(", ", $nomes);
    }

    /**
     * Retorna a coluna autoIncrement ou null se a tabela não tiver.
     */
    private function getColunaAutoIncrement() {
        foreach ($this->colunas as $coluna) {
            if ($coluna->isAutoIncrement()) {
                return $coluna;
            }
        }
        return null;
    }

    /**
     * Verifica se o nome de coluna do banco está mapeado na persistência.
     */
    private function isColunaMapeada($nomeBanco) {
        foreach ($this->colunas as $coluna) {
            if ($coluna->getNomeBanco() === $nomeBanco) {
                return true;
            }
        }
        return false;
    }

    /**
     * Monta o nome do getter da propriedade: "nome" vira "getNome".
     */
    private function getGetter($propriedade) {
        return "get" . ucfirst($propriedade);
    }

    /**
     * Monta o nome do setter da propriedade: "nome" vira "setNome".
     */
    private function getSetter($propriedade) {
        return "set" . ucfirst($propriedade);
    }

    /**
     * Monta a condição do WHERE com as chaves primárias: "id = :id AND ...".
     */
    private function getCondicaoPrimaryKeys() {
        $condicoes = [];
        foreach ($this->getPrimaryKeysObrigatorias() as $coluna) {
            $nomeBanco = $coluna->getNomeBanco();
            $condicoes[] = "$nomeBanco = :$nomeBanco";
        }
        return implode(" AND ", $condicoes);
    }

    /**
     * Monta os parâmetros do WHERE com os valores das chaves primárias do modelo.
     */
    private function getParametrosPrimaryKeys($model) {
        $parametros = [];
        foreach ($this->getPrimaryKeysObrigatorias() as $coluna) {
            $nomeModel = $coluna->getNomeModel();
            $getter = $this->getGetter($nomeModel);
            if (!method_exists($model, $getter)) {
                throw new Exception("O objeto não possui o método $getter.");
            }

            $valor = $model->$getter();
            if ($valor === null) {
                throw new Exception("O valor da chave primária ($nomeModel) não pode ser nulo.");
            }
            $parametros[":" . $coluna->getNomeBanco()] = $valor;
        }
        return $parametros;
    }

    /**
     * Cria o modelo e preenche suas propriedades com os valores da linha do banco.
     */
    private function montarModel($linha) {
        $modelClass = $this->getModelClass();
        $model = new $modelClass();
        foreach ($this->colunas as $coluna) {
            $nomeBanco = $coluna->getNomeBanco();
            $setter = $this->getSetter($coluna->getNomeModel());
            if (method_exists($model, $setter) && array_key_exists($nomeBanco, $linha)) {
                $model->$setter($linha[$nomeBanco]);
            }
        }
        return $model;
    }

    /**
     * Busca um modelo pela chave primária (usa a primeira coluna marcada como chave), ou null.
     */
    public function getById($id) {
        $primaryKeys = $this->getPrimaryKeysObrigatorias();
        return $this->getModelByColumnValue($primaryKeys[0]->getNomeBanco(), $id);
    }

    /**
     * Insere o modelo no banco e devolve o próprio modelo com a chave autoIncrement preenchida.
     * Retorna null se o banco recusar a inserção ou se faltar valor obrigatório (detalhe no Log).
     */
    public function insere($model) {
        $this->duplicidade = false;
        try {
            return $this->executarInsere($model);
        } catch (Exception $ex) {
            Log::erro("Erro ao inserir em " . $this->getTable(), $ex);
            return null;
        }
    }

    /**
     * Altera o registro do modelo, identificado pela chave primária. Retorna true só se o registro existe e foi gravado;
     * false se não existe, se o banco recusar ou se faltar valor obrigatório (detalhe no Log).
     */
    public function altera($model) {
        $this->duplicidade = false;
        try {
            return $this->executarAltera($model);
        } catch (Exception $ex) {
            Log::erro("Erro ao alterar " . $this->getTable(), $ex);
            return false;
        }
    }

    /**
     * Remove o registro do modelo, identificado pela chave primária. Retorna true se executou.
     */
    public function delete($model) {
        try {
            $parametros = $this->getParametrosPrimaryKeys($model);
        } catch (Exception $ex) {
            Log::erro("Erro ao remover de " . $this->getTable(), $ex);
            return false;
        }
        $sql = "DELETE FROM " . $this->getTable() . " WHERE " . $this->getCondicaoPrimaryKeys();
        $query = new Query();
        return $query->executeSql($sql, $parametros);
    }

    /** Monta e executa o INSERT a partir das colunas mapeadas, preenchendo o id gerado no model. */
    private function executarInsere($model) {
        $nomes = [];
        $placeholders = [];
        $parametros = [];

        foreach ($this->colunas as $coluna) {
            $nomeModel = $coluna->getNomeModel();
            $getter = $this->getGetter($nomeModel);
            if ($coluna->isAutoIncrement() || $coluna->isSomenteLeitura() || !method_exists($model, $getter)) {
                continue;
            }

            $nomeBanco = $coluna->getNomeBanco();
            $valor = $model->$getter();
            if ($valor !== null) {
                $nomes[] = $nomeBanco;
                $placeholders[] = ":$nomeBanco";
                $parametros[":$nomeBanco"] = $valor;
            } else if ($coluna->isNotNull()) {
                throw new Exception("O valor da propriedade $nomeModel não pode ser nulo.");
            }
        }

        $sql = "INSERT INTO " . $this->getTable() . " (" . implode(", ", $nomes) . ") VALUES (" . implode(", ", $placeholders) . ")";
        $query = new Query();
        $id = $query->executeInsert($sql, $parametros);
        $this->duplicidade = $query->isDuplicidade();
        if ($id === null) {
            return null;
        }

        $autoIncrement = $this->getColunaAutoIncrement();
        if ($autoIncrement !== null) {
            $setter = $this->getSetter($autoIncrement->getNomeModel());
            if (method_exists($model, $setter)) {
                $model->$setter($id);
            }
        }
        return $model;
    }

    /** Monta e executa o UPDATE das colunas editáveis (fora chave primária e somente leitura). */
    private function executarAltera($model) {
        $expressoes = [];
        $parametros = [];

        foreach ($this->colunas as $coluna) {
            if ($coluna->isPrimaryKey() || $coluna->isSomenteLeitura()) {
                continue;
            }

            $nomeModel = $coluna->getNomeModel();
            $getter = $this->getGetter($nomeModel);
            if (!method_exists($model, $getter)) {
                continue;
            }

            $nomeBanco = $coluna->getNomeBanco();
            $valor = $model->$getter();
            if ($valor !== null) {
                $expressoes[] = "$nomeBanco = :$nomeBanco";
                $parametros[":$nomeBanco"] = $valor;
            } else if ($coluna->isNotNull()) {
                throw new Exception("O valor da propriedade $nomeModel não pode ser nulo.");
            } else {
                $expressoes[] = "$nomeBanco = NULL";
            }
        }

        if (empty($expressoes)) {
            throw new Exception("Não há dados a serem atualizados.");
        }

        $parametros = $parametros + $this->getParametrosPrimaryKeys($model);
        $sql = "UPDATE " . $this->getTable() . " SET " . implode(", ", $expressoes) . " WHERE " . $this->getCondicaoPrimaryKeys();
        $query = new Query();
        $linhas = $query->executeUpdate($sql, $parametros);
        $this->duplicidade = $query->isDuplicidade();
        return $linhas !== null && $linhas > 0;
    }

    /**
     * Busca o primeiro registro em que a coluna do banco tem o valor informado.
     * Retorna o modelo preenchido ou null.
     */
    protected function getModelByColumnValue($coluna, $valor) {
        if (!$this->isColunaMapeada($coluna)) {
            throw new Exception("A coluna $coluna não está mapeada na tabela " . $this->getTable() . ".");
        }

        $sql = "SELECT * FROM " . $this->getTable() . " WHERE $coluna = :$coluna ORDER BY " . $this->getOrdemPrimaryKeys() . " LIMIT 1";
        return $this->getModelBySql($sql, [":$coluna" => $valor]);
    }

    /**
     * Retorna como modelo o primeiro registro do SQL informado, ou null.
     */
    protected function getModelBySql($sql, $parametros = []) {
        $query = new Query();
        $linha = $query->fetch($sql, $parametros);
        $this->erro = $query->isErro();
        if ($linha !== null) {
            return $this->montarModel($linha);
        }
        return null;
    }

    /**
     * Retorna todos os registros da tabela como modelos, pela chave primária, ou null se deu erro no banco.
     */
    public function getAllModels() {
        return $this->getModelsBySql("SELECT * FROM " . $this->getTable() . " ORDER BY " . $this->getOrdemPrimaryKeys());
    }

    /**
     * Retorna todos os registros como mapa chave primária => modelo, na ordem de getAllModels; null se deu erro.
     */
    public function getMapaPorId() {
        $primaryKeys = $this->getPrimaryKeysObrigatorias();
        $getter = $this->getGetter($primaryKeys[0]->getNomeModel());
        $models = $this->getAllModels();
        if ($models === null) {
            return null;
        }

        $mapa = [];
        foreach ($models as $model) {
            $mapa[(int) $model->$getter()] = $model;
        }
        return $mapa;
    }

    /**
     * Monta os parâmetros de uma lista de ids para "IN (...)": [":id0" => 3, ":id1" => 7].
     * Os nomes dos placeholders são gerados aqui, os valores vão sempre por bind.
     */
    protected function getParametrosIds($ids) {
        $parametros = [];
        foreach (array_values($ids) as $indice => $id) {
            $parametros[":id" . $indice] = (int) $id;
        }
        return $parametros;
    }

    /**
     * Cláusula ORDER BY da página. ordens é o mapa fixo nome público => expressão SQL da coluna (a ordem pedida só vale se
     * estiver nele; nada da entrada vira SQL); sem ordem pedida usa o padrão. desempate (ex.: "id DESC") mantém a ordem estável.
     */
    protected function getSqlOrdem($pagina, $ordens, $padrao, $desempate) {
        $ordem = $pagina->getOrdem();
        if ($ordem === null || !isset($ordens[$ordem])) {
            return " ORDER BY " . $padrao;
        }
        $direcao = "DESC";
        if ($pagina->isCrescente()) {
            $direcao = "ASC";
        }
        return " ORDER BY " . $ordens[$ordem] . " " . $direcao . ", " . $desempate;
    }

    /**
     * Cláusula LIMIT/OFFSET da página, com parâmetros nomeados (valores em getParametrosLimite).
     */
    protected function getSqlLimite() {
        return " LIMIT :limite OFFSET :offset";
    }

    /**
     * Valores inteiros de LIMIT e OFFSET da página.
     */
    protected function getParametrosLimite($pagina) {
        return [
            ":limite" => (int) $pagina->getPorPagina(),
            ":offset" => (int) $pagina->getOffset()
        ];
    }

    /**
     * Texto da busca para LIKE "contém": % _ e \ digitados deixam de ser curinga.
     */
    protected function getTermoLike($busca) {
        return "%" . addcslashes($busca, "%_\\") . "%";
    }

    /**
     * Retorna como modelos os registros do SQL informado ([] se não encontrou), ou null se deu erro no banco.
     */
    protected function getModelsBySql($sql, $parametros = []) {
        $query = new Query();
        $linhas = $query->fetchAll($sql, $parametros);
        $this->erro = $query->isErro();
        if ($linhas === null) {
            return null;
        }

        $models = [];
        foreach ($linhas as $linha) {
            $models[] = $this->montarModel($linha);
        }
        return $models;
    }

}
