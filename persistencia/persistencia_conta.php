<?php

namespace Persistencia;

use Model\ModelConta;
use Utils\Query;

/**
 * Persistência das contas bancárias da loja (PIX manual).
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class PersistenciaConta extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelConta::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "conta";
    }

    /** Liga cada coluna da tabela à propriedade do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("titular")->notNull();
        $this->addColuna("documento")->notNull();
        $this->addColuna("banco")->notNull();
        $this->addColuna("agencia");
        $this->addColuna("numero");
        $this->addColuna("tipo_chave", "tipoChave")->notNull();
        $this->addColuna("chave")->notNull();
        $this->addColuna("ativo")->notNull();
    }

    /**
     * Todas (painel), por titular e banco; null se deu erro.
     */
    public function getAllModels() {
        return $this->getModelsBySql("SELECT * FROM conta ORDER BY titular, banco, id");
    }

    /**
     * Quantos meios de pagamento usam a conta (com $somenteAtivos, só os ativos); null se deu erro.
     */
    public function contarRecebimentos($id, $somenteAtivos) {
        $sql = "SELECT COUNT(*) AS total FROM recebimento WHERE id_conta = :id";
        if ($somenteAtivos) {
            $sql .= " AND ativo = 1";
        }
        $query = new Query();
        $linha = $query->fetch($sql, [":id" => (int) $id]);
        if ($linha === null) {
            return null;
        }
        return (int) $linha["total"];
    }

}
