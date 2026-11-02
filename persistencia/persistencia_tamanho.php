<?php

namespace Persistencia;

use Model\ModelTamanho;

/**
 * Persistencia de dados dos tamanhos de roupas.
 * @author Walter Felipe Bachmann
 */
class PersistenciaTamanho extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelTamanho::class;
    }

    public function getTable() {
        return "tamanho";
    }

    public function setRelacionamento() {   
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("nome");
    }

}
