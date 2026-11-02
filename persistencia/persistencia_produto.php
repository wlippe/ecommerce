<?php

namespace Persistencia;

use Model\ModelProduto;

/**
 * Persistência dos produtos.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class PersistenciaProduto extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelProduto::class;
    }

    public function getTable() {
        return "produto";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("nome")->notNull();
        $this->addColuna("sku");
        $this->addColuna("id_categoria", "idCategoria")->foreignKey();
        $this->addColuna("id_modelo", "idModelo")->foreignKey();
        $this->addColuna("preco")->notNull();
        $this->addColuna("preco_promocional", "precoPromocional");
        $this->addColuna("status")->notNull();
        $this->addColuna("descricao");
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
    }

    /**
     * Busca o produto pelo SKU (usado para impedir duplicados).
     */
    public function getBySku($sku) {
        return $this->getModelByColumnValue("sku", $sku);
    }

    /**
     * Retorna todos os produtos, dos atualizados mais recentemente para os mais antigos.
     */
    public function getAllModels() {
        return $this->getModelsBySql("SELECT * FROM produto ORDER BY atualizado_em DESC, id DESC");
    }

    /**
     * Retorna os últimos produtos cadastrados ou atualizados (painel "Produtos recentes").
     */
    public function getRecentes($limite) {
        $sql = "SELECT * FROM produto ORDER BY atualizado_em DESC, id DESC LIMIT :limite";
        return $this->getModelsBySql($sql, [":limite" => (int) $limite]);
    }

    /**
     * Preenche categoria, variações (com cor, tamanho e o próprio produto) e imagens de cada produto da lista.
     * Faz uma consulta por tabela, não uma por produto.
     */
    public function carregarRelacionamentos($produtos) {
        $persistenciaCategoria = new PersistenciaCategoria();
        $persistenciaVariacao = new PersistenciaProdutoVariacao();
        $persistenciaImagem = new PersistenciaProdutoImagem();
        $categorias = $persistenciaCategoria->getMapaPorId();
        $variacoes = $persistenciaVariacao->getAgrupadasPorProduto();
        $imagens = $persistenciaImagem->getAgrupadasPorProduto();

        foreach ($produtos as $produto) {
            $id = (int) $produto->getId();
            $produto->setCategoria(null);
            if ($produto->getIdCategoria() !== null && isset($categorias[(int) $produto->getIdCategoria()])) {
                $produto->setCategoria($categorias[(int) $produto->getIdCategoria()]);
            }

            $produto->setVariacoes([]);
            if (isset($variacoes[$id])) {
                foreach ($variacoes[$id] as $variacao) {
                    $variacao->setProduto($produto);
                }
                $produto->setVariacoes($variacoes[$id]);
            }

            $produto->setImagens([]);
            if (isset($imagens[$id])) {
                $produto->setImagens($imagens[$id]);
            }
        }
        return $produtos;
    }

    /**
     * Retorna só os produtos publicados, para o catálogo público.
     */
    public function getPublicados() {
        $sql = "SELECT * FROM produto WHERE status = :status ORDER BY nome";
        return $this->getModelsBySql($sql, [":status" => ModelProduto::STATUS_PUBLICADO]);
    }

}
