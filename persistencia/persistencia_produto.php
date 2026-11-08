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
        $this->addColuna("id_modelagem", "idModelagem")->foreignKey();
        $this->addColuna("preco")->notNull();
        $this->addColuna("preco_promocional", "precoPromocional");
        $this->addColuna("status")->notNull();
        $this->addColuna("descricao");
        $this->addColuna("peso")->notNull();
        $this->addColuna("altura")->notNull();
        $this->addColuna("largura")->notNull();
        $this->addColuna("comprimento")->notNull();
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

        $persistenciaModelagem = new PersistenciaModelagem();
        $persistenciaVariacao = new PersistenciaVariacao();
        $persistenciaImagem = new PersistenciaImagem();
        $persistenciaGrade = new PersistenciaGrade();
        $persistenciaTamanho = new PersistenciaTamanho();
        $ids = [];
        foreach ($produtos as $produto) {
            $ids[] = (int) $produto->getId();
        }
        $modelagens = $persistenciaModelagem->getMapaPorId();
        $variacoes = $persistenciaVariacao->getAgrupadasPorProduto($ids);
        $imagens = $persistenciaImagem->getAgrupadasPorProduto($ids);
        $grades = $persistenciaGrade->getAgrupadasPorProduto($ids);
        $tamanhos = $persistenciaTamanho->getMapaPorId();
        if ($modelagens === null || $variacoes === null || $imagens === null || $grades === null || $tamanhos === null) {
            return null;
        }

        foreach ($produtos as $produto) {
            $id = (int) $produto->getId();
            $produto->setModelagem(null);
            if ($produto->getIdModelagem() !== null && isset($modelagens[(int) $produto->getIdModelagem()])) {
                $produto->setModelagem($modelagens[(int) $produto->getIdModelagem()]);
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
     * Produtos das variações informadas (itens do carrinho), sem repetir; [] sem ids, null se deu erro.
     */
    public function getByVariacoes($idsVariacao) {
        if (empty($idsVariacao)) {
            return [];
        }
        $parametros = $this->getParametrosIds($idsVariacao);
        $sql = "SELECT * FROM produto WHERE id IN (SELECT id_produto FROM variacao WHERE id IN ("
            . implode(", ", array_keys($parametros)) . ")) ORDER BY id";
        return $this->getModelsBySql($sql, $parametros);
    }

    /**
     * Produtos publicados e rascunhos (sem os arquivados), para o resumo e os alertas do painel.
     */
    public function getNaoArquivados() {
        $sql = "SELECT * FROM produto WHERE status <> :status ORDER BY id";
        return $this->getModelsBySql($sql, [":status" => ModelProduto::STATUS_ARQUIVADO]);
    }

    /**
     * Retorna só os produtos publicados, para o catálogo público.
     */
    public function getPublicados() {
        $sql = "SELECT * FROM produto WHERE status = :status ORDER BY nome, id";
        return $this->getModelsBySql($sql, [":status" => ModelProduto::STATUS_PUBLICADO]);
    }

}
