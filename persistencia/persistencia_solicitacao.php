<?php

namespace Persistencia;

use Model\ModelSolicitacao;
use Utils\Query;

/**
 * Persistência dos itens pedidos em cada devolução ou troca (E45). O item é inserido na solicitação e só a avaliação do painel
 * grava aceita e voltou (avaliar, UPDATE condicional): nunca pelo altera.
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class PersistenciaSolicitacao extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelSolicitacao::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "solicitacao";
    }

    /** Mapeia as colunas da tabela para as propriedades do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_devolucao", "idDevolucao")->notNull()->foreignKey();
        $this->addColuna("id_item", "idItem")->notNull()->foreignKey();
        $this->addColuna("quantidade")->notNull();
        $this->addColuna("id_variacao", "idVariacao")->foreignKey();
        $this->addColuna("aceita")->somenteLeitura();
        $this->addColuna("voltou")->somenteLeitura();
        // Vêm dos JOINs com item, cor e tamanho no getByDevolucao; não existem na tabela.
        $this->addColuna("produto")->somenteLeitura();
        $this->addColuna("id_produto", "idProduto")->somenteLeitura();
        $this->addColuna("cor")->somenteLeitura();
        $this->addColuna("tamanho")->somenteLeitura();
        $this->addColuna("preco")->somenteLeitura();
        $this->addColuna("cor_desejada", "corDesejada")->somenteLeitura();
        $this->addColuna("tamanho_desejado", "tamanhoDesejado")->somenteLeitura();
    }

    /**
     * Itens pedidos da devolução, com a fotografia do item e a variação desejada ([] se nenhum), ou null se deu erro.
     */
    public function getByDevolucao($idDevolucao) {
        $sql = "SELECT s.*, i.produto, i.id_produto, i.cor, i.tamanho, i.preco, cv.nome AS cor_desejada, tv.nome AS tamanho_desejado"
            . " FROM solicitacao s INNER JOIN item i ON i.id = s.id_item"
            . " LEFT JOIN variacao v ON v.id = s.id_variacao LEFT JOIN cor cv ON cv.id = v.id_cor"
            . " LEFT JOIN tamanho tv ON tv.id = v.id_tamanho WHERE s.id_devolucao = :id_devolucao ORDER BY s.id";
        return $this->getModelsBySql($sql, [":id_devolucao" => (int) $idDevolucao]);
    }

    /**
     * Grava a avaliação do item (aceita e voltou), só se ainda não foi avaliado. 1 = gravou; 0 = já avaliado; null se deu erro.
     */
    public function avaliar($id, $aceita, $voltou) {
        $query = new Query();
        return $query->executeUpdate("UPDATE solicitacao SET aceita = :aceita, voltou = :voltou WHERE id = :id AND aceita IS NULL", [
            ":aceita" => (int) $aceita,
            ":voltou" => (int) $voltou,
            ":id" => (int) $id
        ]);
    }

}
