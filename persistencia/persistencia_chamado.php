<?php

namespace Persistencia;

use Model\ModelChamado;
use Utils\Query;

/**
 * Persistência dos chamados de atendimento. Todo acesso do cliente é pelo id do usuário dono. Situação e prazo mudam só por
 * UPDATE condicional (aguardarLoja e encerrar), nunca por altera.
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class PersistenciaChamado extends PersistenciaPadrao {

    const LIMITE_LISTA = 100;
    const ORDENS = [
        "protocolo" => "c.protocolo",
        "assunto" => "c.assunto",
        "cliente" => "u.nome",
        "situacao" => "c.situacao",
        "prazo" => "c.prazo_em",
        "atualizadoEm" => "ultima_atividade"
    ];
    // Painel: o chamado com o nome e o e-mail do cliente (JOIN) e a última atividade.
    const SQL_PAINEL = "SELECT c.*, u.nome AS cliente, u.email AS email, COALESCE((SELECT MAX(m.criado_em) FROM mensagem m WHERE m.id_chamado = c.id), c.criado_em) AS ultima_atividade"
        . " FROM chamado c INNER JOIN usuario u ON u.id = c.id_usuario";
    const SQL_ATIVIDADE = "COALESCE((SELECT MAX(m.criado_em) FROM mensagem m WHERE m.id_chamado = c.id), c.criado_em)";

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelChamado::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "chamado";
    }

    /** Liga cada coluna da tabela à propriedade do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_usuario", "idUsuario")->notNull()->foreignKey();
        $this->addColuna("id_pedido", "idPedido")->foreignKey();
        $this->addColuna("protocolo")->notNull();
        $this->addColuna("assunto")->notNull();
        $this->addColuna("categoria")->notNull();
        $this->addColuna("situacao")->notNull();
        $this->addColuna("prazo_em", "prazoEm");
        $this->addColuna("respondido_em", "respondidoEm")->somenteLeitura();
        $this->addColuna("encerrado_em", "encerradoEm")->somenteLeitura();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
        // Vem de uma subconsulta nas listas; não existe na tabela.
        $this->addColuna("ultima_atividade", "ultimaAtividade")->somenteLeitura();
        // Do JOIN com usuario nas consultas do painel.
        $this->addColuna("cliente")->somenteLeitura();
        $this->addColuna("email")->somenteLeitura();
    }

    /**
     * Chamados do cliente, o de atividade mais recente primeiro (até 100), sem as mensagens ([] se não tem), ou null se deu erro.
     */
    public function getByUsuario($idUsuario) {
        $sql = "SELECT c.*, " . self::SQL_ATIVIDADE . " AS ultima_atividade FROM chamado c WHERE c.id_usuario = :id_usuario"
            . " ORDER BY ultima_atividade DESC, c.id DESC LIMIT " . self::LIMITE_LISTA;
        return $this->getModelsBySql($sql, [":id_usuario" => (int) $idUsuario]);
    }

    /**
     * O chamado só se for do cliente (de outro cliente ou inexistente = null; confira isErro).
     */
    public function getByUsuarioId($idUsuario, $id) {
        $sql = "SELECT c.*, " . self::SQL_ATIVIDADE . " AS ultima_atividade FROM chamado c WHERE c.id = :id AND c.id_usuario = :id_usuario";
        return $this->getModelBySql($sql, [":id" => (int) $id, ":id_usuario" => (int) $idUsuario]);
    }

    /**
     * Trava o chamado do cliente (FOR UPDATE) dentro de transação; de outro cliente ou inexistente = null (confira isErro).
     */
    public function bloquearPorUsuarioId($idUsuario, $id) {
        return $this->getModelBySql("SELECT * FROM chamado WHERE id = :id AND id_usuario = :id_usuario FOR UPDATE",
            [":id" => (int) $id, ":id_usuario" => (int) $idUsuario]);
    }

    /**
     * Trava a linha do cliente (FOR UPDATE) para o limite de chamados abertos valer com requisições ao mesmo tempo.
     * Dentro de transação; devolve false se o cliente não existe ou deu erro.
     */
    public function bloquearUsuario($idUsuario) {
        $query = new Query();
        $linha = $query->fetch("SELECT id FROM usuario WHERE id = :id FOR UPDATE", [":id" => (int) $idUsuario]);
        return $linha !== null;
    }

    /**
     * Quantos chamados do cliente não estão encerrados, ou null se deu erro.
     */
    public function contarAbertos($idUsuario) {
        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM chamado WHERE id_usuario = :id_usuario AND situacao <> :encerrado",
            [":id_usuario" => (int) $idUsuario, ":encerrado" => ModelChamado::SITUACAO_ENCERRADO]);
        if ($linha === null) {
            return null;
        }
        return (int) $linha["total"];
    }

    /**
     * O cliente mandou mensagem: volta a "aguardando a loja" com prazo de 5 dias só se ainda não aguardava (o prazo antigo é mantido) e reabre o encerrado. UPDATE só se
     * a situação ainda é a lida. Devolve as linhas encontradas (1 = mudou; 0 = o chamado mudou antes) ou null se deu erro.
     */
    public function aguardarLoja($id, $situacaoLida) {
        $query = new Query();
        return $query->executeUpdate("UPDATE chamado SET situacao = :nova, prazo_em = CASE WHEN situacao = :aguardando AND prazo_em IS NOT NULL THEN prazo_em ELSE DATE_ADD(NOW(), INTERVAL :dias DAY) END, encerrado_em = NULL"
            . " WHERE id = :id AND situacao = :lida",
            [":nova" => ModelChamado::SITUACAO_AGUARDANDO_LOJA, ":aguardando" => ModelChamado::SITUACAO_AGUARDANDO_LOJA, ":dias" => ModelChamado::PRAZO_RESPOSTA_DIAS, ":id" => (int) $id, ":lida" => (int) $situacaoLida]);
    }

    /**
     * Encerra o chamado (sem prazo, com a hora do encerramento), só se a situação ainda é a lida. Devolve as linhas encontradas
     * (1 = mudou; 0 = mudou antes) ou null se deu erro.
     */
    public function encerrar($id, $situacaoLida) {
        $query = new Query();
        return $query->executeUpdate("UPDATE chamado SET situacao = :nova, prazo_em = NULL, encerrado_em = NOW() WHERE id = :id AND situacao = :lida",
            [":nova" => ModelChamado::SITUACAO_ENCERRADO, ":id" => (int) $id, ":lida" => (int) $situacaoLida]);
    }

    /**
     * Painel: uma página de chamados (busca por protocolo, assunto, nome ou e-mail do cliente; situação e "só vencidos" opcionais),
     * com o cliente. Padrão: aguardando a loja primeiro, pelo prazo mais próximo. Preenche o total da Pagina; null se deu erro.
     */
    public function getPagina($pagina, $situacao, $vencido) {
        $pagina->setTotal(0);
        $condicoes = [];
        $parametros = [];
        if ($situacao !== null) {
            $condicoes[] = "c.situacao = :situacao";
            $parametros[":situacao"] = (int) $situacao;
        }
        if ($vencido) {
            $condicoes[] = "c.situacao = :aguardando AND c.prazo_em < NOW()";
            $parametros[":aguardando"] = ModelChamado::SITUACAO_AGUARDANDO_LOJA;
        }
        if ($pagina->getBusca() !== null) {
            $condicoes[] = "(c.protocolo LIKE :busca1 OR c.assunto LIKE :busca2 OR u.nome LIKE :busca3 OR u.email LIKE :busca4)";
            $termo = $this->getTermoLike($pagina->getBusca());
            $parametros[":busca1"] = $termo;
            $parametros[":busca2"] = $termo;
            $parametros[":busca3"] = $termo;
            $parametros[":busca4"] = $termo;
        }
        $where = "";
        if (!empty($condicoes)) {
            $where = " WHERE " . implode(" AND ", $condicoes);
        }

        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM chamado c INNER JOIN usuario u ON u.id = c.id_usuario" . $where, $parametros);
        if ($linha === null) {
            return null;
        }
        $pagina->setTotal($linha["total"]);

        $sql = self::SQL_PAINEL . $where
            . $this->getSqlOrdem($pagina, self::ORDENS, "(c.situacao <> " . ModelChamado::SITUACAO_AGUARDANDO_LOJA . "), c.prazo_em, c.id DESC", "c.id DESC")
            . $this->getSqlLimite();
        return $this->getModelsBySql($sql, $parametros + $this->getParametrosLimite($pagina));
    }

    /**
     * Painel: o chamado de qualquer cliente com o cliente (nome e e-mail); inexistente = null (confira isErro).
     */
    public function getPainelPorId($id) {
        return $this->getModelBySql(self::SQL_PAINEL . " WHERE c.id = :id", [":id" => (int) $id]);
    }

    /**
     * Trava o chamado (FOR UPDATE) dentro de transação; inexistente = null (confira isErro).
     */
    public function bloquearPorId($id) {
        return $this->getModelBySql("SELECT * FROM chamado WHERE id = :id FOR UPDATE", [":id" => (int) $id]);
    }

    /**
     * Painel: chamados aguardando a loja com o prazo vencido ou que vence em até 1 dia, do mais urgente, numa consulta só
     * (até 100); null se deu erro.
     */
    public function getUrgentes() {
        $sql = self::SQL_PAINEL . " WHERE c.situacao = :aguardando AND c.prazo_em <= DATE_ADD(NOW(), INTERVAL 1 DAY)"
            . " ORDER BY c.prazo_em, c.id LIMIT " . self::LIMITE_LISTA;
        return $this->getModelsBySql($sql, [":aguardando" => ModelChamado::SITUACAO_AGUARDANDO_LOJA]);
    }

    /**
     * A loja respondeu: situação respondido, hora da resposta e sem prazo. UPDATE só se a situação ainda é a lida. Devolve as
     * linhas encontradas (1 = mudou; 0 = o chamado mudou antes) ou null se deu erro.
     */
    public function responderLoja($id, $situacaoLida) {
        $query = new Query();
        return $query->executeUpdate("UPDATE chamado SET situacao = :nova, prazo_em = NULL, respondido_em = NOW() WHERE id = :id AND situacao = :lida",
            [":nova" => ModelChamado::SITUACAO_RESPONDIDO, ":id" => (int) $id, ":lida" => (int) $situacaoLida]);
    }

}
