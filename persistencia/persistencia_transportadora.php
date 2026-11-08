<?php

namespace Persistencia;

use Model\ModelTransportadora;

/**
 * Persistência das transportadoras (Melhor Envio, manual e a linha única da retirada na loja).
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class PersistenciaTransportadora extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelTransportadora::class;
    }

    public function getTable() {
        return "transportadora";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("nome")->notNull();
        $this->addColuna("tipo")->notNull();
        $this->addColuna("ativo")->notNull();
        $this->addColuna("prazo_extra", "prazoExtra")->notNull();
        $this->addColuna("cep");
        $this->addColuna("servicos");
        $this->addColuna("descricao");
    }

    /**
     * Todas (painel), por tipo e nome; null se deu erro.
     */
    public function getAllModels() {
        return $this->getModelsBySql("SELECT * FROM transportadora ORDER BY tipo, nome, id");
    }

    /**
     * Só as ativas, na mesma ordem (cotação do carrinho); null se deu erro.
     */
    public function getAtivas() {
        return $this->getModelsBySql("SELECT * FROM transportadora WHERE ativo = 1 ORDER BY tipo, nome, id");
    }

}
