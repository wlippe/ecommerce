<?php

namespace Persistencia;

use Model\ModelModelo;

/**
 * Persistência das modelagens de camiseta.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class PersistenciaModelo extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelModelo::class;
    }

    public function getTable() {
        return "modelo";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("nome")->notNull();
    }

    /**
     * Retorna todas as modelagens em ordem alfabética.
     */
    public function getAllModels() {
        return $this->getModelsBySql("SELECT * FROM modelo ORDER BY nome");
    }

    /**
     * Busca a modelagem pelo nome (usado para impedir duplicados).
     */
    public function getByNome($nome) {
        return $this->getModelByColumnValue("nome", $nome);
    }

}
