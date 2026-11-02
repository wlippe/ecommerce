<?php

namespace Persistencia;

use Model\ModelProdutoImagem;

/**
 * Persistência das imagens dos produtos.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class PersistenciaProdutoImagem extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelProdutoImagem::class;
    }

    public function getTable() {
        return "produto_imagem";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_produto", "idProduto")->notNull()->foreignKey();
        $this->addColuna("arquivo")->notNull();
        $this->addColuna("ordem")->notNull();
    }

    /**
     * Retorna as imagens do produto com a capa primeiro.
     */
    public function getByProduto($idProduto) {
        $sql = "SELECT * FROM produto_imagem WHERE id_produto = :id_produto ORDER BY ordem, id";
        return $this->getModelsBySql($sql, [":id_produto" => (int) $idProduto]);
    }

    /**
     * Todas as imagens agrupadas por produto (id do produto => lista), com a capa primeiro.
     */
    public function getAgrupadasPorProduto() {
        $mapa = [];
        foreach ($this->getModelsBySql("SELECT * FROM produto_imagem ORDER BY id_produto, ordem, id") as $imagem) {
            $mapa[(int) $imagem->getIdProduto()][] = $imagem;
        }
        return $mapa;
    }

}
