<?php

namespace Persistencia;

use Model\ModelDevolucao;
use Utils\Query;

/**
 * Persistência das devoluções por arrependimento. A devolução é inserida uma vez (uma por pedido) e depois só muda de situação
 * por transição condicional (transicionar): nunca pelo altera, que regravaria a linha inteira.
 * @author Walter Felipe Bachmann
 * @since 09/11/2026
 */
class PersistenciaDevolucao extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelDevolucao::class;
    }

    public function getTable() {
        return "devolucao";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_pedido", "idPedido")->notNull()->foreignKey();
        $this->addColuna("id_usuario", "idUsuario")->notNull()->foreignKey();
        $this->addColuna("protocolo")->notNull();
        $this->addColuna("motivo");
        $this->addColuna("situacao")->notNull();
        $this->addColuna("observacao");
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
    }

    /**
     * A devolução do pedido, ou null se não existe (confira isErro). Sem FOR UPDATE de propósito: todo escritor da devolução
     * trava o pedido antes, e quem já travou o pedido pode ler a devolução sem outra trava (evita gap lock na chave única).
     */
    public function getByPedido($idPedido) {
        return $this->getModelBySql("SELECT * FROM devolucao WHERE id_pedido = :id_pedido", [":id_pedido" => (int) $idPedido]);
    }

    /**
     * Devoluções dos pedidos informados (id do pedido => devolução; pedido sem devolução não aparece), ou null se deu erro.
     */
    public function getMapaPorPedidos($idsPedido) {
        $mapa = [];
        if (empty($idsPedido)) {
            return $mapa;
        }
        $parametros = $this->getParametrosIds($idsPedido);
        $sql = "SELECT * FROM devolucao WHERE id_pedido IN (" . implode(", ", array_keys($parametros)) . ")";
        $devolucoes = $this->getModelsBySql($sql, $parametros);
        if ($devolucoes === null) {
            return null;
        }
        foreach ($devolucoes as $devolucao) {
            $mapa[(int) $devolucao->getIdPedido()] = $devolucao;
        }
        return $mapa;
    }

    /**
     * Grava a transição: situação e observação de $novo, só se a devolução ainda estiver na situação lida em $atual. Devolve as
     * linhas encontradas (1 = mudou; 0 = mudou antes) ou null se deu erro. Motivo e protocolo nunca são regravados.
     */
    public function transicionar($atual, $novo) {
        $sql = "UPDATE devolucao SET situacao = :situacao, observacao = :observacao WHERE id = :id AND situacao = :situacao_lida";
        $query = new Query();
        return $query->executeUpdate($sql, [
            ":situacao" => (int) $novo->getSituacao(),
            ":observacao" => $novo->getObservacao(),
            ":id" => (int) $atual->getId(),
            ":situacao_lida" => (int) $atual->getSituacao()
        ]);
    }

}
