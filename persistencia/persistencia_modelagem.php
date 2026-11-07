<?php

namespace Persistencia;

use Model\ModelModelagem;
use Utils\Query;

/**
 * Persistência das modelagens de camiseta.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class PersistenciaModelagem extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelModelagem::class;
    }

    public function getTable() {
        return "modelagem";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("nome")->notNull();
    }

    /**
     * Retorna todas as modelagens em ordem alfabética.
     */
    public function getAllModels() {
        return $this->getModelsBySql("SELECT * FROM modelagem ORDER BY nome");
    }

    /**
     * Busca a modelagem pelo nome (usado para impedir duplicados).
     */
    public function getByNome($nome) {
        return $this->getModelByColumnValue("nome", $nome);
    }

    /**
     * Indica se a modelagem é usada por algum produto (o banco recusa a remoção).
     */
    public function isEmUso($id) {
        $query = new Query();
        $linha = $query->fetch("SELECT 1 FROM produto WHERE id_modelagem = :id LIMIT 1", [":id" => (int) $id]);
        return $linha !== null;
    }

}
