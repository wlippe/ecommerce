<?php

namespace Persistencia;

use Model\ModelRecebimento;

/**
 * Persistência dos meios de pagamento do checkout.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class PersistenciaRecebimento extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelRecebimento::class;
    }

    public function getTable() {
        return "recebimento";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("tipo")->notNull();
        $this->addColuna("nome")->notNull();
        $this->addColuna("instrucoes");
        $this->addColuna("ordem")->notNull();
        $this->addColuna("ativo")->notNull();
        $this->addColuna("id_conta", "idConta")->foreignKey();
    }

    /**
     * Todos (painel), pela ordem de exibição; null se deu erro.
     */
    public function getAllModels() {
        return $this->getModelsBySql("SELECT * FROM recebimento ORDER BY ordem, nome, id");
    }

    /**
     * Os que podem ser escolhidos no checkout: ativos e, no PIX manual, com a conta ativa; null se deu erro.
     */
    public function getDisponiveis() {
        $sql = "SELECT r.* FROM recebimento r LEFT JOIN conta c ON c.id = r.id_conta "
            . "WHERE r.ativo = 1 AND (r.tipo <> :pix OR c.ativo = 1) ORDER BY r.ordem, r.nome, r.id";
        return $this->getModelsBySql($sql, [":pix" => ModelRecebimento::TIPO_PIX_MANUAL]);
    }

}
