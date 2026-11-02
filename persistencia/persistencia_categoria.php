<?php

namespace Persistencia;

use Model\ModelCategoria;

/**
 * Persistência das categorias de produto.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class PersistenciaCategoria extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelCategoria::class;
    }

    public function getTable() {
        return "categoria";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("nome")->notNull();
    }

    /**
     * Retorna todas as categorias em ordem alfabética.
     */
    public function getAllModels() {
        return $this->getModelsBySql("SELECT * FROM categoria ORDER BY nome");
    }

    /**
     * Busca a categoria pelo nome (usado para impedir duplicados).
     */
    public function getByNome($nome) {
        return $this->getModelByColumnValue("nome", $nome);
    }

}
