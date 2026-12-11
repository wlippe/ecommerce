<?php

namespace Persistencia;

use Model\ModelCampanha;
use Model\ModelNotificacao;
use Utils\Query;

/**
 * Persistência das campanhas de e-mail (E56). Situação, destinatarios e as datas são só leitura no mapeamento e mudam por UPDATE
 * condicional (iniciar, cancelar, concluir, atualizarDestinatarios); o altera só regrava assunto, mensagem e segmento.
 * enviados, falhas e autor vêm da consulta da lista (subconsulta agregada e JOIN); não existem na tabela.
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class PersistenciaCampanha extends PersistenciaPadrao {

    // Ordenações da lista do painel: nome público (query "ordem") => coluna. Só estas valem.
    const ORDENS = [
        "assunto" => "c.assunto",
        "segmento" => "c.segmento",
        "situacao" => "c.situacao",
        "destinatarios" => "c.destinatarios",
        "criadoEm" => "c.criado_em",
        "atualizadoEm" => "c.atualizado_em"
    ];

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelCampanha::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "campanha";
    }

    /** Liga cada coluna da tabela à propriedade do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("assunto")->notNull();
        $this->addColuna("mensagem")->notNull();
        $this->addColuna("segmento")->notNull();
        $this->addColuna("situacao")->somenteLeitura();
        $this->addColuna("id_usuario", "idUsuario")->notNull()->foreignKey();
        $this->addColuna("destinatarios")->somenteLeitura();
        $this->addColuna("iniciada_em", "iniciadaEm")->somenteLeitura();
        $this->addColuna("concluida_em", "concluidaEm")->somenteLeitura();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
        // Vêm da lista do painel (subconsulta e JOIN); não existem na tabela.
        $this->addColuna("enviados")->somenteLeitura();
        $this->addColuna("falhas")->somenteLeitura();
        $this->addColuna("autor")->somenteLeitura();
    }

    /** SQL base da lista do painel, com os agregados de cada linha. */
    private function getSqlPainel() {
        return "SELECT c.*, u.nome AS autor,"
            . " (SELECT COUNT(*) FROM notificacao n WHERE n.id_campanha = c.id AND n.situacao = " . ModelNotificacao::SITUACAO_ENVIADO . ") AS enviados,"
            . " (SELECT COUNT(*) FROM notificacao n WHERE n.id_campanha = c.id AND n.situacao = " . ModelNotificacao::SITUACAO_FALHA . ") AS falhas"
            . " FROM campanha c INNER JOIN usuario u ON u.id = c.id_usuario";
    }

    /**
     * Uma página das campanhas (da mais recente para a mais antiga, ou na ordem da Pagina), com a busca no assunto, os enviados e
     * as falhas. Preenche o total com um COUNT à parte; [] se nenhuma, null se deu erro.
     */
    public function getPagina($pagina) {
        $pagina->setTotal(0);
        $where = "";
        $parametros = [];
        if ($pagina->getBusca() !== null) {
            $where = " WHERE c.assunto LIKE :busca";
            $parametros[":busca"] = $this->getTermoLike($pagina->getBusca());
        }
        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM campanha c" . $where, $parametros);
        if ($linha === null) {
            return null;
        }
        $pagina->setTotal($linha["total"]);
        $sql = $this->getSqlPainel() . $where . $this->getSqlOrdem($pagina, self::ORDENS, "c.id DESC", "c.id DESC") . $this->getSqlLimite();
        return $this->getModelsBySql($sql, $parametros + $this->getParametrosLimite($pagina));
    }

    /**
     * A campanha no formato do painel (com autor, enviados e falhas); null se não existe (confira isErro).
     */
    public function getPainelPorId($id) {
        return $this->getModelBySql($this->getSqlPainel() . " WHERE c.id = :id", [":id" => (int) $id]);
    }

    /**
     * Trava a campanha (FOR UPDATE) e a devolve como está agora; null se não existe (confira isErro).
     */
    public function bloquear($id) {
        return $this->getModelBySql("SELECT * FROM campanha WHERE id = :id FOR UPDATE", [":id" => (int) $id]);
    }

    /**
     * As campanhas em envio, da mais antiga para a mais nova. null se deu erro.
     */
    public function getEnviando() {
        return $this->getModelsBySql("SELECT * FROM campanha WHERE situacao = :situacao ORDER BY iniciada_em, id",
            [":situacao" => ModelCampanha::SITUACAO_ENVIANDO]);
    }

    /**
     * Rascunho vira enviando (UPDATE condicional). 1 = iniciou; 0 = já não é rascunho; null se deu erro.
     */
    public function iniciar($id) {
        $query = new Query();
        return $query->executeUpdate("UPDATE campanha SET situacao = :nova, iniciada_em = NOW() WHERE id = :id AND situacao = :atual", [
            ":nova" => ModelCampanha::SITUACAO_ENVIANDO,
            ":id" => (int) $id,
            ":atual" => ModelCampanha::SITUACAO_RASCUNHO
        ]);
    }

    /**
     * Rascunho ou enviando vira cancelada (UPDATE condicional). 1 = cancelou; 0 = já concluída ou cancelada; null se deu erro.
     */
    public function cancelar($id) {
        $query = new Query();
        return $query->executeUpdate("UPDATE campanha SET situacao = :nova WHERE id = :id AND situacao IN (:rascunho, :enviando)", [
            ":nova" => ModelCampanha::SITUACAO_CANCELADA,
            ":id" => (int) $id,
            ":rascunho" => ModelCampanha::SITUACAO_RASCUNHO,
            ":enviando" => ModelCampanha::SITUACAO_ENVIANDO
        ]);
    }

    /**
     * Enviando vira concluída (UPDATE condicional). 1 = concluiu; 0 = já mudou; null se deu erro.
     */
    public function concluir($id) {
        $query = new Query();
        return $query->executeUpdate("UPDATE campanha SET situacao = :nova, concluida_em = NOW() WHERE id = :id AND situacao = :atual", [
            ":nova" => ModelCampanha::SITUACAO_CONCLUIDA,
            ":id" => (int) $id,
            ":atual" => ModelCampanha::SITUACAO_ENVIANDO
        ]);
    }

    /**
     * Regrava destinatarios com quantas notificações a campanha já tem (recontagem: repetir não soma duas vezes). Só em envio.
     */
    public function atualizarDestinatarios($id) {
        $query = new Query();
        return $query->executeUpdate("UPDATE campanha SET destinatarios = (SELECT COUNT(*) FROM notificacao WHERE id_campanha = :id_notificacao)"
            . " WHERE id = :id AND situacao = :enviando", [
            ":id_notificacao" => (int) $id,
            ":id" => (int) $id,
            ":enviando" => ModelCampanha::SITUACAO_ENVIANDO
        ]);
    }

}
