<?php

namespace Persistencia;

use Model\ModelNotificacao;
use Utils\Query;

/**
 * Persistência das notificações por e-mail. A linha é inserida com o evento (na transação do pedido) e depois só muda por
 * UPDATE condicional (iniciarTentativa e concluir): nunca o altera, que regravaria a linha inteira.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class PersistenciaNotificacao extends PersistenciaPadrao {

    // Ordenações da lista do painel: nome público (query "ordem") => coluna. Só estas valem.
    const ORDENS = [
        "criadoEm" => "criado_em",
        "idPedido" => "id_pedido",
        "eventoTexto" => "evento",
        "email" => "email",
        "situacao" => "situacao",
        "tentativas" => "tentativas"
    ];

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelNotificacao::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "notificacao";
    }

    /** Mapeia as colunas da tabela para as propriedades do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_pedido", "idPedido")->foreignKey();
        $this->addColuna("id_campanha", "idCampanha")->foreignKey();
        $this->addColuna("evento")->notNull();
        $this->addColuna("email")->notNull();
        $this->addColuna("assunto")->notNull();
        $this->addColuna("mensagem")->notNull();
        $this->addColuna("situacao")->notNull();
        $this->addColuna("tentativas")->notNull();
        $this->addColuna("enviado_em", "enviadoEm")->somenteLeitura();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
    }

    /**
     * Uma página das notificações das situações informadas (lista de ModelNotificacao::SITUACAO_*), com a busca (e-mail,
     * assunto ou número do pedido) e a ordem da Pagina (padrão: da mais nova para a mais antiga). Preenche o total da
     * Pagina com um COUNT à parte; [] se nenhuma, null se deu erro.
     */
    public function getPagina($situacoes, $pagina, $incluirCampanhas = true) {
        $pagina->setTotal(0);
        if (empty($situacoes)) {
            return [];
        }
        $nomes = [];
        $parametros = [];
        foreach (array_values($situacoes) as $indice => $situacao) {
            $nome = ":situacao" . $indice;
            $nomes[] = $nome;
            $parametros[$nome] = (int) $situacao;
        }
        $where = " WHERE situacao IN (" . implode(", ", $nomes) . ")";
        if (!$incluirCampanhas) {
            $where .= " AND evento <> :campanha";
            $parametros[":campanha"] = ModelNotificacao::EVENTO_CAMPANHA;
        }
        if ($pagina->getBusca() !== null) {
            $where .= " AND (email LIKE :busca1 OR assunto LIKE :busca2 OR id_pedido = :idPedido)";
            $termo = $this->getTermoLike($pagina->getBusca());
            $parametros[":busca1"] = $termo;
            $parametros[":busca2"] = $termo;
            $idPedido = null;
            if (ctype_digit($pagina->getBusca()) && strlen($pagina->getBusca()) <= 9) {
                $idPedido = (int) $pagina->getBusca();
            }
            $parametros[":idPedido"] = $idPedido;
        }

        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM notificacao" . $where, $parametros);
        if ($linha === null) {
            return null;
        }
        $pagina->setTotal($linha["total"]);

        $sql = "SELECT * FROM notificacao" . $where
            . $this->getSqlOrdem($pagina, self::ORDENS, "criado_em DESC, id DESC", "id DESC")
            . $this->getSqlLimite();
        return $this->getModelsBySql($sql, $parametros + $this->getParametrosLimite($pagina));
    }

    /**
     * Notificações do pedido, da mais antiga para a mais nova ([] se nenhuma), ou null se deu erro.
     */
    public function getByPedido($idPedido) {
        $sql = "SELECT * FROM notificacao WHERE id_pedido = :id_pedido ORDER BY criado_em, id";
        return $this->getModelsBySql($sql, [":id_pedido" => (int) $idPedido]);
    }

    /**
     * Notificações de carrinho e campanha PENDENTES, sem nenhuma tentativa e criadas há mais de N minutos (sobras de uma execução
     * interrompida), da mais antiga para a mais nova, até o limite ([] se nenhuma), ou null se deu erro.
     */
    public function getParadas($minutos, $limite) {
        $sql = "SELECT * FROM notificacao WHERE situacao = :pendente AND tentativas = 0 AND evento IN (:e8, :e9)"
            . " AND criado_em < DATE_SUB(NOW(), INTERVAL :minutos MINUTE) ORDER BY criado_em, id LIMIT :limite";
        return $this->getModelsBySql($sql, [
            ":pendente" => ModelNotificacao::SITUACAO_PENDENTE,
            ":e8" => ModelNotificacao::EVENTO_CARRINHO,
            ":e9" => ModelNotificacao::EVENTO_CAMPANHA,
            ":minutos" => (int) $minutos,
            ":limite" => (int) $limite
        ]);
    }

    /**
     * Reserva a próxima tentativa de envio: soma 1 em tentativas só se a linha ainda não foi enviada e continua com a
     * contagem lida. Dois envios ao mesmo tempo (duplo clique, dois administradores) não passam juntos: o segundo encontra a
     * contagem já mudada. true se reservou; false se não reservou ou se deu erro (nesse caso, não envia).
     */
    public function iniciarTentativa($id, $tentativasLidas) {
        $sql = "UPDATE notificacao SET tentativas = tentativas + 1"
            . " WHERE id = :id AND situacao <> :enviado AND tentativas = :tentativas";
        $query = new Query();
        $linhas = $query->executeUpdate($sql, [
            ":id" => (int) $id,
            ":enviado" => ModelNotificacao::SITUACAO_ENVIADO,
            ":tentativas" => (int) $tentativasLidas
        ]);
        return $linhas === 1;
    }

    /**
     * Exclusão da conta (LGPD): apaga as notificações NÃO enviadas (pendente ou falha) dos eventos de reposição, carrinho,
     * campanha e atendimento do e-mail. true se não deu erro.
     */
    public function removerNaoEnviadasDoEmail($email) {
        $query = new Query();
        return $query->executeSql("DELETE FROM notificacao WHERE email = :email AND situacao <> :enviado AND evento IN (:e7, :e8, :e9, :e10)",
            $this->getParametrosEventosDoTitular($email) + [":enviado" => ModelNotificacao::SITUACAO_ENVIADO]);
    }

    /**
     * Exclusão da conta (LGPD): troca o e-mail das notificações já enviadas desses eventos pelo e-mail anonimizado. O e-mail
     * é único na campanha, então o UPDATE não colide com outra linha da mesma campanha. true se não deu erro.
     */
    public function anonimizarEnviadasDoEmail($email, $emailAnonimo) {
        $query = new Query();
        return $query->executeSql("UPDATE notificacao SET email = :anonimo WHERE email = :email AND evento IN (:e7, :e8, :e9, :e10)",
            $this->getParametrosEventosDoTitular($email) + [":anonimo" => $emailAnonimo]);
    }

    /** Parâmetros do e-mail e dos eventos de marketing e atendimento do titular. */
    private function getParametrosEventosDoTitular($email) {
        return [
            ":email" => $email,
            ":e7" => ModelNotificacao::EVENTO_REPOSICAO,
            ":e8" => ModelNotificacao::EVENTO_CARRINHO,
            ":e9" => ModelNotificacao::EVENTO_CAMPANHA,
            ":e10" => ModelNotificacao::EVENTO_ATENDIMENTO
        ];
    }

    /**
     * Grava o resultado do envio (ENVIADO com a hora do banco, ou FALHA), só se a linha ainda não foi enviada. true se gravou.
     */
    public function concluir($id, $enviado) {
        $situacao = ModelNotificacao::SITUACAO_FALHA;
        $enviadoEm = "enviado_em";
        if ($enviado) {
            $situacao = ModelNotificacao::SITUACAO_ENVIADO;
            $enviadoEm = "NOW()";
        }
        $sql = "UPDATE notificacao SET situacao = :situacao, enviado_em = " . $enviadoEm
            . " WHERE id = :id AND situacao <> :enviado";
        $query = new Query();
        $linhas = $query->executeUpdate($sql, [
            ":situacao" => $situacao,
            ":id" => (int) $id,
            ":enviado" => ModelNotificacao::SITUACAO_ENVIADO
        ]);
        return $linhas === 1;
    }

}
