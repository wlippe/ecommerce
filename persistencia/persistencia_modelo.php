<?php

namespace Persistencia;

use Model\ModelModelo;

/**
 * Persistencia de dados dos modelos de roupas.
 * @author Walter Felipe Bachmann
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
        $this->addColuna("nome");
    }

}
