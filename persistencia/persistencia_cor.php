<?php

namespace Persistencia;

use Model\ModelCor;

/**
 * Persistencia de dados dos modelos de roupas.
 * @author Walter Felipe Bachmann
 */
class PersistenciaCor extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelCor::class;
    }

    public function getTable() {
        return "cor";
    }

    public function setRelacionamento() {   
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("nome");
        $this->addColuna("hex");
    }

}
