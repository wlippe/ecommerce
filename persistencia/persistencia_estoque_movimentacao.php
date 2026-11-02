<?php

namespace Persistencia;

use Model\ModelEstoqueMovimentacao;

/**
 * Persistência do histórico de movimentações de estoque.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class PersistenciaEstoqueMovimentacao extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelEstoqueMovimentacao::class;
    }

    public function getTable() {
        return "estoque_movimentacao";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_variacao", "idVariacao")->notNull()->foreignKey();
        $this->addColuna("id_usuario", "idUsuario")->notNull()->foreignKey();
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
        $sql = "SELECT * FROM estoque_movimentacao WHERE id_variacao = :id_variacao ORDER BY criado_em DESC, id DESC";
        return $this->getModelsBySql($sql, [":id_variacao" => (int) $idVariacao]);
    }

}
