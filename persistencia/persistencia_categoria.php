<?php

namespace Persistencia;

use Model\ModelCategoria;
use Utils\Query;

/**
 * Persistência das categorias de produto.
 * @author Walter Felipe Bachmann
 * @since 29/11/2026
 */
class PersistenciaCategoria extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelCategoria::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "categoria";
    }

    /** Liga cada coluna da tabela à propriedade do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("nome")->notNull();
        $this->addColuna("ordem")->notNull();
        $this->addColuna("ativo")->notNull();
    }

    /**
     * Retorna todas as categorias (ativas ou não) por ordem e nome.
     */
    public function getAllModels() {
        return $this->getModelsBySql("SELECT * FROM categoria ORDER BY ordem, nome");
    }

    /**
     * Retorna só as categorias ativas por ordem e nome (vitrine e cadastro novo).
     */
    public function getAtivas() {
        return $this->getModelsBySql("SELECT * FROM categoria WHERE ativo = 1 ORDER BY ordem, nome");
    }

    /**
     * Retorna a ordem para uma categoria nova entrar no fim da lista.
     */
    public function getProximaOrdem() {
        $query = new Query();
        $linha = $query->fetch("SELECT COALESCE(MAX(ordem), 0) + 1 AS proxima FROM categoria");
        if ($linha === null) {
            return 1;
        }
        return (int) $linha["proxima"];
    }

    /**
     * Busca a categoria pelo nome (usado para impedir duplicados).
     */
    public function getByNome($nome) {
        return $this->getModelByColumnValue("nome", $nome);
    }

    /**
     * Indica se a categoria é usada por algum produto (o banco recusa a remoção).
     */
    public function isEmUso($id) {
        $query = new Query();
        $linha = $query->fetch("SELECT 1 FROM produto WHERE id_categoria = :id LIMIT 1", [":id" => (int) $id]);
        if ($linha !== null) {
            return true;
        }
        // Promoção automática (E53) que usa a categoria também segura a exclusão.
        $linha = $query->fetch("SELECT 1 FROM promocao WHERE id_categoria = :id1 OR id_combo = :id2 LIMIT 1", [":id1" => (int) $id, ":id2" => (int) $id]);
        return $linha !== null;
    }

}
