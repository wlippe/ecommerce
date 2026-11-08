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

    // Teto da lista do painel: as falhas e pendentes são poucas; o histórico de enviados é só consulta.
    const LIMITE_LISTA = 500;

    public function getModelClass() {
        return ModelNotificacao::class;
    }

    public function getTable() {
        return "notificacao";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_pedido", "idPedido")->foreignKey();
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
     * Notificações das situações informadas (lista de ModelNotificacao::SITUACAO_*), da mais nova para a mais antiga, até
     * LIMITE_LISTA; [] se nenhuma, null se deu erro.
     */
    public function getBySituacoes($situacoes) {
        if (empty($situacoes)) {
            return [];
        }
        $parametros = [];
        $nomes = [];
        foreach (array_values($situacoes) as $indice => $situacao) {
            $nome = ":situacao" . $indice;
            $nomes[] = $nome;
            $parametros[$nome] = (int) $situacao;
        }
        $sql = "SELECT * FROM notificacao WHERE situacao IN (" . implode(", ", $nomes) . ")"
            . " ORDER BY criado_em DESC, id DESC LIMIT " . self::LIMITE_LISTA;
        return $this->getModelsBySql($sql, $parametros);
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
