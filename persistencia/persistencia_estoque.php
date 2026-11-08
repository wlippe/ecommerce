<?php

namespace Persistencia;

use Model\ModelEstoque;

/**
 * Persistência do histórico de movimentações de estoque.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class PersistenciaEstoque extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelEstoque::class;
    }

    public function getTable() {
        return "estoque";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_variacao", "idVariacao")->notNull()->foreignKey();
        $this->addColuna("id_usuario", "idUsuario")->foreignKey();
        $this->addColuna("id_pedido", "idPedido")->foreignKey();
        $this->addColuna("tipo")->notNull();
        $this->addColuna("quantidade")->notNull();
        $this->addColuna("saldo_resultante", "saldoResultante")->notNull();
        $this->addColuna("referencia");
        $this->addColuna("observacoes");
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
    }

    /**
     * Retorna o histórico da variação, da movimentação mais recente para a mais antiga.
     */
    public function getByVariacao($idVariacao) {
        $sql = "SELECT * FROM estoque WHERE id_variacao = :id_variacao ORDER BY criado_em DESC, id DESC";
        return $this->getModelsBySql($sql, [":id_variacao" => (int) $idVariacao]);
    }

}
