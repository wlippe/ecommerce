<?php

namespace Persistencia;

use Model\ModelItem;
use Utils\Query;

/**
 * Persistência dos itens do pedido (fotografia gravada uma vez, na criação do pedido).
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class PersistenciaItem extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelItem::class;
    }

    public function getTable() {
        return "item";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_pedido", "idPedido")->notNull()->foreignKey();
        $this->addColuna("id_variacao", "idVariacao")->foreignKey();
        $this->addColuna("id_produto", "idProduto")->foreignKey();
        $this->addColuna("produto")->notNull();
        $this->addColuna("sku");
        $this->addColuna("cor")->notNull();
        $this->addColuna("hex")->notNull();
        $this->addColuna("tamanho")->notNull();
        $this->addColuna("capa");
        $this->addColuna("preco")->notNull();
        $this->addColuna("preco_normal", "precoNormal")->notNull();
        $this->addColuna("quantidade")->notNull();
        $this->addColuna("subtotal")->notNull();
    }

    /**
     * Itens dos pedidos informados agrupados por pedido (id do pedido => lista, na ordem de inclusão); null se deu erro.
     */
    public function getAgrupadosPorPedido($idsPedido) {
        $mapa = [];
        if (empty($idsPedido)) {
            return $mapa;
        }
        $parametros = $this->getParametrosIds($idsPedido);
        $sql = "SELECT * FROM item WHERE id_pedido IN (" . implode(", ", array_keys($parametros)) . ") ORDER BY id_pedido, id";
        $itens = $this->getModelsBySql($sql, $parametros);
        if ($itens === null) {
            return null;
        }
        foreach ($itens as $item) {
            $mapa[(int) $item->getIdPedido()][] = $item;
        }
        return $mapa;
    }

    /**
     * Quantos itens de pedido são do produto (pela coluna ou por uma variação dele); null se deu erro.
     */
    public function contarPorProduto($idProduto) {
        $sql = "SELECT COUNT(*) AS total FROM item WHERE id_produto = :id_produto"
            . " OR id_variacao IN (SELECT id FROM variacao WHERE id_produto = :id_produto_variacao)";
        return $this->contar($sql, [":id_produto" => (int) $idProduto, ":id_produto_variacao" => (int) $idProduto]);
    }

    /**
     * Quantos itens de pedido são da variação; null se deu erro.
     */
    public function contarPorVariacao($idVariacao) {
        $sql = "SELECT COUNT(*) AS total FROM item WHERE id_variacao = :id_variacao";
        return $this->contar($sql, [":id_variacao" => (int) $idVariacao]);
    }

    private function contar($sql, $parametros) {
        $query = new Query();
        $linha = $query->fetch($sql, $parametros);
        if ($linha === null) {
            return null;
        }
        return (int) $linha["total"];
    }

}
