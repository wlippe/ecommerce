<?php

namespace Persistencia;

use Model\ModelGrupo;
use Model\ModelItem;
use Model\ModelRanking;
use Model\ModelSegmento;
use Utils\Query;

/**
 * Persistência dos itens do pedido (fotografia gravada uma vez, na criação do pedido).
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class PersistenciaItem extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelItem::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "item";
    }

    /** Mapeia as colunas da tabela para as propriedades do model. */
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
        $this->addColuna("custo");
        $this->addColuna("quantidade")->notNull();
        $this->addColuna("subtotal")->notNull();
        $this->addColuna("desconto_promocao", "descontoPromocao")->notNull();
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

    /** Executa um COUNT(*) e devolve o total, ou null se deu erro. */
    private function contar($sql, $parametros) {
        $query = new Query();
        $linha = $query->fetch($sql, $parametros);
        if ($linha === null) {
            return null;
        }
        return (int) $linha["total"];
    }

    /**
     * Ranking de mais vendidos dos pedidos pagos no período ($condicaoPagos e $parametros vêm da PersistenciaPedido, alias "p"):
     * por nome do produto da fotografia do item, mais peças primeiro (depois a receita), até $limite; null se deu erro.
     */
    public function getRanking($condicaoPagos, $parametros, $limite) {
        $sql = "SELECT i.produto, SUM(i.quantidade) AS pecas, CAST(ROUND(SUM(i.subtotal) * 100) AS SIGNED) AS receita"
            . " FROM item i INNER JOIN pedido p ON p.id = i.id_pedido WHERE " . $condicaoPagos
            . " GROUP BY i.produto ORDER BY pecas DESC, receita DESC, i.produto LIMIT :limite";
        $query = new Query();
        $linhas = $query->fetchAll($sql, $parametros + [":limite" => (int) $limite]);
        if ($linhas === null) {
            return null;
        }
        $ranking = [];
        foreach ($linhas as $linha) {
            $item = new ModelRanking();
            $item->setProduto($linha["produto"])->setPecas($linha["pecas"])->setReceita($linha["receita"]);
            $ranking[] = $item;
        }
        return $ranking;
    }

    /**
     * Peças e receita dos pedidos pagos no período ($condicaoPagos e $parametros, alias "p") por categoria (do produto atual: sem
     * categoria ou produto removido têm nome próprio), por cor e por tamanho (os dois pela fotografia do item), uma consulta
     * agregada cada, mais peças primeiro. Devolve o ModelSegmento só com as listas; null se deu erro.
     */
    public function getSegmento($condicaoPagos, $parametros) {
        $base = " FROM item i INNER JOIN pedido p ON p.id = i.id_pedido";
        $soma = "SUM(i.quantidade) AS quantidade, CAST(ROUND(SUM(i.subtotal) * 100) AS SIGNED) AS valor";
        $ordem = " ORDER BY quantidade DESC, valor DESC, rotulo";
        $nomeCategoria = "CASE WHEN i.id_produto IS NULL THEN '" . ModelSegmento::PRODUTO_REMOVIDO . "'"
            . " WHEN c.id IS NULL THEN '" . ModelSegmento::SEM_CATEGORIA . "' ELSE c.nome END";
        $query = new Query();
        $categorias = $query->fetchAll("SELECT " . $nomeCategoria . " AS rotulo, " . $soma . $base
            . " LEFT JOIN produto pr ON pr.id = i.id_produto LEFT JOIN categoria c ON c.id = pr.id_categoria WHERE " . $condicaoPagos
            . " GROUP BY rotulo" . $ordem, $parametros);
        $cores = $query->fetchAll("SELECT i.cor AS rotulo, " . $soma . $base . " WHERE " . $condicaoPagos . " GROUP BY i.cor" . $ordem, $parametros);
        $tamanhos = $query->fetchAll("SELECT i.tamanho AS rotulo, " . $soma . $base . " WHERE " . $condicaoPagos . " GROUP BY i.tamanho" . $ordem, $parametros);
        if ($categorias === null || $cores === null || $tamanhos === null) {
            return null;
        }
        $segmento = new ModelSegmento();
        $segmento->setCategorias($this->montarGrupos($categorias))->setCores($this->montarGrupos($cores))->setTamanhos($this->montarGrupos($tamanhos));
        return $segmento;
    }

    /** Converte as linhas agrupadas em models de grupo (nome, quantidade e valor). */
    private function montarGrupos($linhas) {
        $grupos = [];
        foreach ($linhas as $linha) {
            $grupo = new ModelGrupo();
            $grupo->setNome($linha["rotulo"])->setQuantidade($linha["quantidade"])->setValor($linha["valor"]);
            $grupos[] = $grupo;
        }
        return $grupos;
    }

    /**
     * Preenche no financeiro as peças, a receita dos itens e o custo dos itens com custo na fotografia, dos pedidos pagos no
     * período ($condicaoPagos e $parametros, alias "p"), numa consulta agregada; false se deu erro.
     */
    public function preencherMargem($financeiro, $condicaoPagos, $parametros) {
        $sql = "SELECT COALESCE(SUM(i.quantidade), 0) AS pecas,"
            . " COALESCE(SUM(CASE WHEN i.custo IS NOT NULL THEN i.quantidade ELSE 0 END), 0) AS pecas_com_custo,"
            . " CAST(ROUND(COALESCE(SUM(i.subtotal), 0) * 100) AS SIGNED) AS receita_itens,"
            . " CAST(ROUND(COALESCE(SUM(CASE WHEN i.custo IS NOT NULL THEN i.subtotal END), 0) * 100) AS SIGNED) AS receita_com_custo,"
            . " CAST(ROUND(COALESCE(SUM(i.custo * i.quantidade), 0) * 100) AS SIGNED) AS custo"
            . " FROM item i INNER JOIN pedido p ON p.id = i.id_pedido WHERE " . $condicaoPagos;
        $query = new Query();
        $linha = $query->fetch($sql, $parametros);
        if ($linha === null) {
            return false;
        }
        $financeiro->setPecas($linha["pecas"])->setPecasComCusto($linha["pecas_com_custo"]);
        $financeiro->setReceitaItens($linha["receita_itens"])->setReceitaComCusto($linha["receita_com_custo"])->setCusto($linha["custo"]);
        return true;
    }

}
