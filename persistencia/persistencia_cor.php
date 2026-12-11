<?php

namespace Persistencia;

use Model\ModelCor;
use Utils\Query;

/**
 * Persistência das cores das variações.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class PersistenciaCor extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelCor::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "cor";
    }

    /** Liga cada coluna da tabela à propriedade do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("nome")->notNull();
        $this->addColuna("hex")->notNull();
    }

    /**
     * Retorna todas as cores em ordem alfabética.
     */
    public function getAllModels() {
        return $this->getModelsBySql("SELECT * FROM cor ORDER BY nome");
    }

    /**
     * Busca a cor pelo nome (usado para impedir duplicados).
     */
    public function getByNome($nome) {
        return $this->getModelByColumnValue("nome", $nome);
    }

    /**
     * Indica se a cor é usada por alguma variação de produto (o banco recusa a remoção).
     */
    public function isEmUso($id) {
        $query = new Query();
        $linha = $query->fetch("SELECT 1 FROM variacao WHERE id_cor = :id LIMIT 1", [":id" => (int) $id]);
        return $linha !== null;
    }

}
