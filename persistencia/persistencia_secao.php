<?php

namespace Persistencia;

use Model\ModelSecao;
use Utils\Query;

/**
 * Persistência das seções da home da loja. A ordem muda só por gravarOrdem (troca com a vizinha, numa transação do controller).
 * @author Walter Felipe Bachmann
 * @since 29/11/2026
 */
class PersistenciaSecao extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelSecao::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "secao";
    }

    /** Mapeia as colunas da tabela para as propriedades do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("titulo")->notNull();
        $this->addColuna("tipo")->notNull();
        $this->addColuna("ordem")->notNull();
        $this->addColuna("ativo")->notNull();
        $this->addColuna("limite")->notNull();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
    }

    /**
     * Seções ativas na ordem da loja; null se deu erro.
     */
    public function getAtivas() {
        return $this->getModelsBySql("SELECT * FROM secao WHERE ativo = 1 ORDER BY ordem, id");
    }

    /**
     * Todas as seções na ordem da loja, cada uma com os ids dos produtos destacados (idsProdutos); null se deu erro.
     */
    public function getTodas() {
        $secoes = $this->getModelsBySql("SELECT * FROM secao ORDER BY ordem, id");
        if ($secoes === null) {
            return null;
        }
        $persistenciaDestaque = new PersistenciaDestaque();
        $destaques = $persistenciaDestaque->getIdsAgrupadosPorSecao();
        if ($destaques === null) {
            return null;
        }
        foreach ($secoes as $secao) {
            $ids = [];
            if (isset($destaques[(int) $secao->getId()])) {
                $ids = $destaques[(int) $secao->getId()];
            }
            $secao->setIdsProdutos($ids);
        }
        return $secoes;
    }

    /**
     * Quantidade de seções cadastradas; null se deu erro.
     */
    public function contar() {
        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM secao");
        if ($linha === null) {
            return null;
        }
        return (int) $linha["total"];
    }

    /**
     * Próxima posição da lista (maior ordem + 1); null se deu erro.
     */
    public function getProximaOrdem() {
        $query = new Query();
        $linha = $query->fetch("SELECT COALESCE(MAX(ordem), 0) + 1 AS proxima FROM secao");
        if ($linha === null) {
            return null;
        }
        return (int) $linha["proxima"];
    }

    /**
     * Trava e devolve todas as seções na ordem da loja (para trocar posições na transação); null se deu erro.
     */
    public function bloquearTodas() {
        return $this->getModelsBySql("SELECT * FROM secao ORDER BY ordem, id FOR UPDATE");
    }

    /**
     * Grava a posição de uma seção (só a coluna ordem); true se gravou.
     */
    public function gravarOrdem($id, $ordem) {
        $query = new Query();
        return $query->executeUpdate("UPDATE secao SET ordem = :ordem WHERE id = :id", [":ordem" => (int) $ordem, ":id" => (int) $id]) !== null;
    }

}
