<?php

namespace Persistencia;

use Model\ModelFuncionalidade;
use Model\ModelPergunta;
use Utils\Query;

/**
 * Persistência das perguntas frequentes. A ordem muda só por trocarOrdem (troca com a vizinha, numa transação do controller).
 * @author Walter Felipe Bachmann
 * @since 29/11/2026
 */
class PersistenciaPergunta extends PersistenciaPadrao {

    // Ordenações da lista do painel: nome público (query "ordem") => coluna. Só estas valem.
    const ORDENS = [
        "ordem" => "ordem",
        "pergunta" => "pergunta",
        "ativo" => "ativo",
        "atualizadoEm" => "atualizado_em"
    ];

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelPergunta::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "pergunta";
    }

    /** Mapeia as colunas da tabela para as propriedades do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("pergunta")->notNull();
        $this->addColuna("resposta")->notNull();
        $this->addColuna("ordem")->notNull();
        $this->addColuna("ativo")->notNull();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
    }

    /**
     * Perguntas visíveis ao público, por ordem: só as ativas, e nenhuma se o liga/desliga geral das páginas da loja está
     * desligado (as perguntas seguem a mesma regra das páginas); null se deu erro.
     */
    public function getAtivas() {
        // F03: sem a funcionalidade "perguntas" (ou sem "paginas", de que depende) nenhuma pergunta é pública.
        $funcionalidade = new PersistenciaFuncionalidade();
        if (!$funcionalidade->isAtiva(ModelFuncionalidade::CHAVE_PERGUNTAS)) {
            return [];
        }
        return $this->getModelsBySql("SELECT * FROM pergunta WHERE ativo = 1 AND " . PersistenciaPagina::SQL_GERAL_LIGADO
            . " ORDER BY ordem, id");
    }

    /**
     * Uma página das perguntas (todas, ativas ou não), com a busca (pergunta ou resposta) e a ordem da Pagina (padrão: a ordem
     * da loja). Preenche o total da Pagina com um COUNT à parte; [] se nenhuma, null se deu erro.
     */
    public function getPagina($pagina) {
        $pagina->setTotal(0);
        $where = "";
        $parametros = [];
        if ($pagina->getBusca() !== null) {
            $where = " WHERE (pergunta LIKE :busca1 OR resposta LIKE :busca2)";
            $termo = $this->getTermoLike($pagina->getBusca());
            $parametros = [":busca1" => $termo, ":busca2" => $termo];
        }

        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM pergunta" . $where, $parametros);
        if ($linha === null) {
            return null;
        }
        $pagina->setTotal($linha["total"]);

        $sql = "SELECT * FROM pergunta" . $where
            . $this->getSqlOrdem($pagina, self::ORDENS, "ordem, id", "id")
            . $this->getSqlLimite();
        return $this->getModelsBySql($sql, $parametros + $this->getParametrosLimite($pagina));
    }

    /**
     * Próxima posição da lista (maior ordem + 1); null se deu erro.
     */
    public function getProximaOrdem() {
        $query = new Query();
        $linha = $query->fetch("SELECT COALESCE(MAX(ordem), 0) + 1 AS proxima FROM pergunta");
        if ($linha === null) {
            return null;
        }
        return (int) $linha["proxima"];
    }

    /**
     * Trava e devolve todas as perguntas na ordem da loja (para trocar posições na transação); null se deu erro.
     */
    public function bloquearTodas() {
        return $this->getModelsBySql("SELECT * FROM pergunta ORDER BY ordem, id FOR UPDATE");
    }

    /**
     * Grava a posição de uma pergunta (só a coluna ordem); true se gravou.
     */
    public function gravarOrdem($id, $ordem) {
        $query = new Query();
        return $query->executeUpdate("UPDATE pergunta SET ordem = :ordem WHERE id = :id", [":ordem" => (int) $ordem, ":id" => (int) $id]) !== null;
    }

}
