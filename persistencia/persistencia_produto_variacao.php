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

    /**
     * Todas as variações agrupadas por produto (id do produto => lista), já com cor e tamanho carregados.
     */
    public function getAgrupadasPorProduto() {
        $persistenciaCor = new PersistenciaCor();
        $persistenciaTamanho = new PersistenciaTamanho();
        $cores = $persistenciaCor->getMapaPorId();
        $tamanhos = $persistenciaTamanho->getMapaPorId();

        $mapa = [];
        foreach ($this->getModelsBySql("SELECT * FROM produto_variacao ORDER BY id_produto, id_cor, id_tamanho") as $variacao) {
            $this->carregarCorTamanho($variacao, $cores, $tamanhos);
            $mapa[(int) $variacao->getIdProduto()][] = $variacao;
        }
        return $mapa;
    }

    /**
     * Preenche cor e tamanho da variação a partir dos mapas id => model.
     */
    public function carregarCorTamanho($variacao, $cores, $tamanhos) {
        if (isset($cores[(int) $variacao->getIdCor()])) {
            $variacao->setCor($cores[(int) $variacao->getIdCor()]);
        }
        if (isset($tamanhos[(int) $variacao->getIdTamanho()])) {
            $variacao->setTamanho($tamanhos[(int) $variacao->getIdTamanho()]);
        }
        return $variacao;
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
     * Com $bloquear, trava a linha até o fim da transação (SELECT ... FOR UPDATE), para movimentar estoque.
     */
    public function getByProdutoCorTamanho($idProduto, $idCor, $idTamanho, $bloquear = false) {
        $sql = "SELECT * FROM produto_variacao WHERE id_produto = :id_produto AND id_cor = :id_cor AND id_tamanho = :id_tamanho";
        if ($bloquear) {
            $sql .= " FOR UPDATE";
        }
        return $this->getModelBySql($sql, [
            ":id_produto" => (int) $idProduto,
            ":id_cor" => (int) $idCor,
            ":id_tamanho" => (int) $idTamanho
        ]);
    }

}
