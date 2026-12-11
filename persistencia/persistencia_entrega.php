<?php

namespace Persistencia;

use Model\ModelEntrega;
use Utils\Log;
use Utils\Query;

/**
 * Persistência das etiquetas do Melhor Envio (E29). A linha é inserida na transação com o pedido travado (situação gerando) e
 * depois só muda por UPDATE condicional pela situação e pelo passo lidos (transicionar, retomar): nunca o altera.
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class PersistenciaEntrega extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelEntrega::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "entrega";
    }

    /** Liga cada coluna da tabela à propriedade do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_pedido", "idPedido")->notNull()->foreignKey();
        $this->addColuna("id_usuario", "idUsuario")->foreignKey();
        $this->addColuna("externo");
        $this->addColuna("protocolo");
        $this->addColuna("servico")->notNull();
        $this->addColuna("transportadora");
        $this->addColuna("custo");
        $this->addColuna("situacao")->notNull();
        $this->addColuna("passo")->notNull();
        $this->addColuna("rastreio");
        $this->addColuna("etiqueta");
        $this->addColuna("consultado_em", "consultadoEm")->somenteLeitura();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
    }

    /**
     * Recusado: a etiqueta só muda por transicionar e retomar.
     */
    public function altera($model) {
        Log::erro("Tentativa de alterar uma etiqueta pelo altera.");
        return false;
    }

    /**
     * A etiqueta mais recente do pedido (a ativa, se houver), ou null (confira isErro).
     */
    public function getAtual($idPedido) {
        $sql = "SELECT * FROM entrega WHERE id_pedido = :id_pedido ORDER BY id DESC LIMIT 1";
        return $this->getModelBySql($sql, [":id_pedido" => (int) $idPedido]);
    }

    /**
     * A etiqueta com o id do Melhor Envio informado (sem diferenciar maiúsculas), ou null (confira isErro).
     */
    public function getByExterno($externo) {
        $sql = "SELECT * FROM entrega WHERE externo = :externo";
        return $this->getModelBySql($sql, [":externo" => strtolower((string) $externo)]);
    }

    /**
     * Grava situação, passo, id e protocolo do Melhor Envio, custo, rastreio e URL de $novo só se a linha ainda estiver na
     * situação e no passo lidos em $atual. Devolve as linhas encontradas (1 = mudou; 0 = outra requisição mudou antes) ou null.
     */
    public function transicionar($atual, $novo) {
        $sql = "UPDATE entrega SET situacao = :situacao, passo = :passo, externo = :externo, protocolo = :protocolo, custo = :custo,"
            . " rastreio = :rastreio, etiqueta = :etiqueta WHERE id = :id AND situacao = :situacao_lida AND passo = :passo_lido";
        $query = new Query();
        return $query->executeUpdate($sql, [
            ":situacao" => (int) $novo->getSituacao(),
            ":passo" => (int) $novo->getPasso(),
            ":externo" => $novo->getExterno(),
            ":protocolo" => $novo->getProtocolo(),
            ":custo" => $novo->getCusto(),
            ":rastreio" => $novo->getRastreio(),
            ":etiqueta" => $novo->getEtiqueta(),
            ":id" => (int) $atual->getId(),
            ":situacao_lida" => (int) $atual->getSituacao(),
            ":passo_lido" => (int) $atual->getPasso()
        ]);
    }

    /**
     * "Tentar novamente": reserva o fluxo parado (falha ou travado) para esta requisição, voltando à situação do passo
     * concluído e renovando atualizado_em, só se nada mudou desde a leitura. Duas requisições juntas: só uma ganha. 1 = reservou.
     */
    public function retomar($atual, $situacao) {
        $sql = "UPDATE entrega SET situacao = :situacao, atualizado_em = NOW() WHERE id = :id AND situacao = :situacao_lida"
            . " AND passo = :passo_lido AND atualizado_em = :atualizado_lido";
        $query = new Query();
        return $query->executeUpdate($sql, [
            ":situacao" => (int) $situacao,
            ":id" => (int) $atual->getId(),
            ":situacao_lida" => (int) $atual->getSituacao(),
            ":passo_lido" => (int) $atual->getPasso(),
            ":atualizado_lido" => (string) $atual->getAtualizadoEm()
        ]);
    }

    /**
     * Marca a consulta do rastreio se a última foi há mais de $segundos: 1 = pode consultar agora, 0 = consultado há
     * instantes, null = erro. O webhook passa 0 (sempre marca).
     */
    public function reservarConsulta($id, $segundos) {
        $sql = "UPDATE entrega SET consultado_em = NOW() WHERE id = :id"
            . " AND (consultado_em IS NULL OR consultado_em <= NOW() - INTERVAL :segundos SECOND)";
        $query = new Query();
        return $query->executeUpdate($sql, [":id" => (int) $id, ":segundos" => (int) $segundos]);
    }

}
