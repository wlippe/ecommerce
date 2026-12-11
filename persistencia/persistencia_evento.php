<?php

namespace Persistencia;

use Model\ModelEvento;
use Utils\Log;
use Utils\Query;

/**
 * Persistência das notificações (webhooks) dos provedores de pagamento. A linha é inserida ao chegar (situação recebido) e
 * depois só muda por UPDATE condicional (iniciarTentativa, concluir): nunca pelo altera.
 * @author Walter Felipe Bachmann
 * @since 29/11/2026
 */
class PersistenciaEvento extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelEvento::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "evento";
    }

    /** Liga cada coluna da tabela à propriedade do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("provedor")->notNull();
        $this->addColuna("externo")->notNull();
        $this->addColuna("tipo");
        $this->addColuna("recurso");
        $this->addColuna("id_pagamento", "idPagamento")->foreignKey();
        $this->addColuna("situacao")->notNull();
        $this->addColuna("tentativas")->notNull();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        $this->addColuna("processado_em", "processadoEm")->somenteLeitura();
    }

    /**
     * Recusado: a linha só muda por iniciarTentativa e concluir.
     */
    public function altera($model) {
        Log::erro("Tentativa de alterar uma notificação de provedor pelo altera.");
        return false;
    }

    /**
     * A notificação já registrada do provedor com esse id, ou null (confira isErro).
     */
    public function getByExterno($provedor, $externo) {
        $sql = "SELECT * FROM evento WHERE provedor = :provedor AND externo = :externo";
        return $this->getModelBySql($sql, [":provedor" => (int) $provedor, ":externo" => (string) $externo]);
    }

    /**
     * Reserva o reprocessamento de uma notificação repetida que ficou com erro (ou parada em recebido): só se ainda não foi
     * concluída e a contagem lida ainda for a atual, então duas entregas juntas não processam duas vezes. true se reservou.
     */
    public function iniciarTentativa($id, $tentativasLidas) {
        $sql = "UPDATE evento SET tentativas = tentativas + 1, situacao = :recebido"
            . " WHERE id = :id AND situacao IN (:recebido_lido, :erro) AND tentativas = :tentativas";
        $query = new Query();
        $linhas = $query->executeUpdate($sql, [
            ":recebido" => ModelEvento::SITUACAO_RECEBIDO,
            ":id" => (int) $id,
            ":recebido_lido" => ModelEvento::SITUACAO_RECEBIDO,
            ":erro" => ModelEvento::SITUACAO_ERRO,
            ":tentativas" => (int) $tentativasLidas
        ]);
        return $linhas === 1;
    }

    /**
     * Grava o resultado (processado, ignorado ou erro) e a cobrança achada; processado e ignorado levam a hora do banco.
     * true se gravou.
     */
    public function concluir($id, $situacao, $idPagamento) {
        $processadoEm = "NULL";
        if ((int) $situacao === ModelEvento::SITUACAO_PROCESSADO || (int) $situacao === ModelEvento::SITUACAO_IGNORADO) {
            $processadoEm = "NOW()";
        }
        $sql = "UPDATE evento SET situacao = :situacao, id_pagamento = :id_pagamento, processado_em = " . $processadoEm
            . " WHERE id = :id";
        $query = new Query();
        return $query->executeUpdate($sql, [
            ":situacao" => (int) $situacao,
            ":id_pagamento" => $idPagamento,
            ":id" => (int) $id
        ]) !== null;
    }

}
