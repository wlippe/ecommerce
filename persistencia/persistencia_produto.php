<?php

namespace Persistencia;

use Model\ModelPedido;
use Model\ModelProduto;

/**
 * Persistência dos produtos.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class PersistenciaProduto extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelProduto::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "produto";
    }

    /** Mapeia as colunas da tabela para as propriedades do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("nome")->notNull();
        $this->addColuna("sku");
        $this->addColuna("id_modelagem", "idModelagem")->foreignKey();
        $this->addColuna("id_categoria", "idCategoria")->foreignKey();
        $this->addColuna("preco")->notNull();
        $this->addColuna("preco_promocional", "precoPromocional");
        $this->addColuna("custo");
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
     * Preenche modelagem, categoria, variações (com cor, tamanho e o próprio produto), imagens e grade de tamanhos de cada produto.
     * Faz uma consulta por tabela, não uma por produto, e só busca os relacionamentos dos produtos da lista.
     * Devolve null se a lista veio null ou se deu erro no banco.
     */
    public function carregarRelacionamentos($produtos) {
        if ($produtos === null) {
            return null;
        }

        $persistenciaModelagem = new PersistenciaModelagem();
        $persistenciaCategoria = new PersistenciaCategoria();
        $persistenciaVariacao = new PersistenciaVariacao();
        $persistenciaImagem = new PersistenciaImagem();
        $persistenciaGrade = new PersistenciaGrade();
        $persistenciaTamanho = new PersistenciaTamanho();
        $ids = [];
        foreach ($produtos as $produto) {
            $ids[] = (int) $produto->getId();
        }
        $modelagens = $persistenciaModelagem->getMapaPorId();
        $categorias = $persistenciaCategoria->getMapaPorId();
        $variacoes = $persistenciaVariacao->getAgrupadasPorProduto($ids);
        $imagens = $persistenciaImagem->getAgrupadasPorProduto($ids);
        $grades = $persistenciaGrade->getAgrupadasPorProduto($ids);
        $tamanhos = $persistenciaTamanho->getMapaPorId();
        if ($modelagens === null || $categorias === null || $variacoes === null || $imagens === null || $grades === null || $tamanhos === null) {
            return null;
        }

        foreach ($produtos as $produto) {
            $id = (int) $produto->getId();
            $produto->setModelagem(null);
            if ($produto->getIdModelagem() !== null && isset($modelagens[(int) $produto->getIdModelagem()])) {
                $produto->setModelagem($modelagens[(int) $produto->getIdModelagem()]);
            }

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

    /**
     * Busca o produto só se estiver publicado (página do produto): null se não existe, não está publicado ou deu erro (confira isErro()).
     */
    public function getPublicadoPorId($id) {
        $sql = "SELECT * FROM produto WHERE id = :id AND status = :status";
        return $this->getModelBySql($sql, [":id" => (int) $id, ":status" => ModelProduto::STATUS_PUBLICADO]);
    }

    /**
     * Candidatos da seção "novidades" da home: publicados mais recentes primeiro (criado_em, depois id); null se deu erro.
     */
    public function getNovidades($limite) {
        $sql = "SELECT * FROM produto WHERE status = :status ORDER BY criado_em DESC, id DESC LIMIT :limite";
        return $this->getModelsBySql($sql, [":status" => ModelProduto::STATUS_PUBLICADO, ":limite" => (int) $limite]);
    }

    /**
     * Candidatos da seção "ofertas" da home: publicados com preço promocional menor que o normal, maior desconto (percentual) primeiro; null se deu erro.
     */
    public function getEmOferta($limite) {
        $sql = "SELECT * FROM produto WHERE status = :status AND preco_promocional IS NOT NULL AND preco_promocional > 0"
            . " AND preco_promocional < preco ORDER BY (preco - preco_promocional) / preco DESC, id LIMIT :limite";
        return $this->getModelsBySql($sql, [":status" => ModelProduto::STATUS_PUBLICADO, ":limite" => (int) $limite]);
    }

    /**
     * Candidatos da seção "mais vendidos" da home: publicados com mais unidades vendidas (soma de item.quantidade dos pedidos pagos ou concluídos,
     * com pagamento aprovado, pagos nos últimos $dias dias), numa consulta agregada; null se deu erro.
     */
    public function getMaisVendidos($limite, $dias) {
        $sql = "SELECT p.* FROM produto p INNER JOIN ("
            . " SELECT i.id_produto, SUM(i.quantidade) AS vendidos FROM item i INNER JOIN pedido pe ON pe.id = i.id_pedido"
            . " WHERE pe.situacao IN (:pago, :concluido) AND pe.pagamento_situacao = :aprovado AND i.id_produto IS NOT NULL"
            . " AND pe.pago_em >= DATE_SUB(NOW(), INTERVAL :dias DAY) GROUP BY i.id_produto"
            . ") v ON v.id_produto = p.id WHERE p.status = :status ORDER BY v.vendidos DESC, p.id LIMIT :limite";
        return $this->getModelsBySql($sql, [
            ":pago" => ModelPedido::SITUACAO_PAGO,
            ":concluido" => ModelPedido::SITUACAO_CONCLUIDO,
            ":aprovado" => ModelPedido::PAGAMENTO_APROVADO,
            ":dias" => (int) $dias,
            ":status" => ModelProduto::STATUS_PUBLICADO,
            ":limite" => (int) $limite
        ]);
    }

    /**
     * Favoritos do cliente que continuam publicados (E51), do favorito mais novo ao mais antigo; null se deu erro.
     */
    public function getFavoritos($idUsuario) {
        $sql = "SELECT p.* FROM produto p INNER JOIN favorito f ON f.id_produto = p.id"
            . " WHERE f.id_usuario = :id_usuario AND p.status = :status ORDER BY f.id DESC";
        return $this->getModelsBySql($sql, [":id_usuario" => (int) $idUsuario, ":status" => ModelProduto::STATUS_PUBLICADO]);
    }

    /**
     * Candidatos da seção manual da home: os produtos publicados destacados na seção, na ordem escolhida; null se deu erro.
     */
    public function getDestacados($idSecao, $limite) {
        $sql = "SELECT p.* FROM produto p INNER JOIN destaque d ON d.id_produto = p.id"
            . " WHERE d.id_secao = :secao AND p.status = :status ORDER BY d.ordem, d.id LIMIT :limite";
        return $this->getModelsBySql($sql, [":secao" => (int) $idSecao, ":status" => ModelProduto::STATUS_PUBLICADO, ":limite" => (int) $limite]);
    }

}
