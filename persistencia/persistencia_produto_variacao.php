<?php

namespace Persistencia;

use Model\ModelProdutoVariacao;

/**
 * Persistência das variações (cor x tamanho) e do estoque dos produtos.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class PersistenciaProdutoVariacao extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelProdutoVariacao::class;
    }

    public function getTable() {
        return "produto_variacao";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_produto", "idProduto")->notNull()->foreignKey();
        $this->addColuna("id_cor", "idCor")->notNull()->foreignKey();
        $this->addColuna("id_tamanho", "idTamanho")->notNull()->foreignKey();
        $this->addColuna("quantidade")->notNull();
    }

    public function getById($id) {
        return $this->getModelByColumnValue("id", $id);
    }

    /**
     * Retorna as variações do produto.
     */
    public function getByProduto($idProduto) {
        $sql = "SELECT * FROM produto_variacao WHERE id_produto = :id_produto ORDER BY id_cor, id_tamanho";
        return $this->getModelsBySql($sql, [":id_produto" => (int) $idProduto]);
    }

    /**
     * Busca a variação exata do produto na cor e no tamanho informados, ou null.
     */
    public function getByProdutoCorTamanho($idProduto, $idCor, $idTamanho) {
        $sql = "SELECT * FROM produto_variacao WHERE id_produto = :id_produto AND id_cor = :id_cor AND id_tamanho = :id_tamanho";
        return $this->getModelBySql($sql, [
            ":id_produto" => (int) $idProduto,
            ":id_cor" => (int) $idCor,
            ":id_tamanho" => (int) $idTamanho
        ]);
    }

}
