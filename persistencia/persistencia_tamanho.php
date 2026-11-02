<?php

namespace Persistencia;

use Model\ModelTamanho;

/**
 * Persistência dos tamanhos de roupa.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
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
     * Busca o tamanho pelo nome (usado para impedir duplicados).
     */
    public function getByNome($nome) {
        return $this->getModelByColumnValue("nome", $nome);
    }

}
