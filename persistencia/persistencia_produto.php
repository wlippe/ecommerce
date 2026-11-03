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
     * Retorna os últimos produtos cadastrados, pelos maiores ids (painel "Produtos recentes").
     */
    public function getRecentes($limite) {
        $sql = "SELECT * FROM produto ORDER BY id DESC LIMIT :limite";
        return $this->getModelsBySql($sql, [":limite" => (int) $limite]);
    }

    /**
     * Preenche modelagem, variações (com cor, tamanho e o próprio produto), imagens e grade de tamanhos de cada produto.
     * Faz uma consulta por tabela, não uma por produto, e só busca os relacionamentos dos produtos da lista.
     * Devolve null se a lista veio null ou se deu erro no banco.
     */
    public function carregarRelacionamentos($produtos) {
        if ($produtos === null) {
            return null;
        }

        $persistenciaModelo = new PersistenciaModelo();
        $persistenciaVariacao = new PersistenciaVariacao();
        $persistenciaImagem = new PersistenciaImagem();
        $persistenciaGrade = new PersistenciaGrade();
        $persistenciaTamanho = new PersistenciaTamanho();
        $ids = [];
        foreach ($produtos as $produto) {
            $ids[] = (int) $produto->getId();
        }
        $modelos = $persistenciaModelo->getMapaPorId();
        $variacoes = $persistenciaVariacao->getAgrupadasPorProduto($ids);
        $imagens = $persistenciaImagem->getAgrupadasPorProduto($ids);
        $grades = $persistenciaGrade->getAgrupadasPorProduto($ids);
        $tamanhos = $persistenciaTamanho->getMapaPorId();
        if ($modelos === null || $variacoes === null || $imagens === null || $grades === null || $tamanhos === null) {
            return null;
        }

        foreach ($produtos as $produto) {
            $id = (int) $produto->getId();
            $produto->setModelo(null);
            if ($produto->getIdModelo() !== null && isset($modelos[(int) $produto->getIdModelo()])) {
                $produto->setModelo($modelos[(int) $produto->getIdModelo()]);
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
            $grade = [];
            if (isset($grades[$id])) {
                foreach ($grades[$id] as $item) {
                    if (isset($tamanhos[(int) $item->getIdTamanho()])) {
                        $grade[] = $tamanhos[(int) $item->getIdTamanho()];
                    }
                }
            }
            $produto->setTamanhos($grade);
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
