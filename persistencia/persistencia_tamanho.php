<?php

namespace Persistencia;

use Model\ModelTamanho;
use Utils\Query;

/**
 * Persistência dos tamanhos de roupa.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class PersistenciaTamanho extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelTamanho::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "tamanho";
    }

    /** Mapeia as colunas da tabela para as propriedades do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("nome")->notNull();
        $this->addColuna("ordem")->notNull();
    }

    /**
     * Retorna todos os tamanhos na ordem de exibição.
     */
    public function getAllModels() {
        return $this->getModelsBySql("SELECT * FROM tamanho ORDER BY ordem, nome");
    }

    /**
     * Retorna a ordem para um tamanho novo entrar no fim da lista.
     */
    public function getProximaOrdem() {
        $query = new Query();
        $linha = $query->fetch("SELECT COALESCE(MAX(ordem), 0) + 1 AS proxima FROM tamanho");
        if ($linha === null) {
            return 1;
        }
        return (int) $linha["proxima"];
    }

    /**
     * Busca o tamanho pelo nome (usado para impedir duplicados).
     */
    public function getByNome($nome) {
        return $this->getModelByColumnValue("nome", $nome);
    }

    /**
     * Indica se o tamanho é usado por alguma variação ou grade de produto (o banco recusa a remoção).
     */
    public function isEmUso($id) {
        $query = new Query();
        $sql = "SELECT 1 FROM variacao WHERE id_tamanho = :id UNION ALL SELECT 1 FROM grade WHERE id_tamanho = :id_grade LIMIT 1";
        $linha = $query->fetch($sql, [":id" => (int) $id, ":id_grade" => (int) $id]);
        return $linha !== null;
    }

}
