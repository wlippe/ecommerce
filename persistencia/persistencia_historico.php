<?php

namespace Persistencia;

use Model\ModelHistorico;

/**
 * Persistência da linha do tempo dos pedidos. Os eventos só são inseridos (registrar), na transação da mudança do pedido;
 * nunca se alteram nem se apagam.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class PersistenciaHistorico extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelHistorico::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "historico";
    }

    /** Liga cada coluna da tabela à propriedade do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_pedido", "idPedido")->notNull()->foreignKey();
        $this->addColuna("id_usuario", "idUsuario")->foreignKey();
        $this->addColuna("situacao")->notNull();
        $this->addColuna("descricao")->notNull();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        // Vem do JOIN com usuario no getByPedido; não existe na tabela.
        $this->addColuna("autor")->somenteLeitura();
    }

    /**
     * Grava um evento do pedido, para chamar dentro da transação da mudança (quem muda o pedido registra junto): situação do
     * pedido depois do evento, descrição curta sem dados pessoais e o usuário autor (null = Sistema). true se gravou.
     */
    public function registrar($idPedido, $situacao, $descricao, $idUsuario = null) {
        $historico = new ModelHistorico();
        $historico->setIdPedido((int) $idPedido);
        $historico->setIdUsuario($idUsuario);
        $historico->setSituacao((int) $situacao);
        $historico->setDescricao(mb_substr((string) $descricao, 0, ModelHistorico::TAMANHO_DESCRICAO));
        return $this->insere($historico) !== null;
    }

    /**
     * Eventos do pedido em ordem cronológica, com o nome do autor ([] se nenhum), ou null se deu erro.
     */
    public function getByPedido($idPedido) {
        $sql = "SELECT h.*, u.nome AS autor FROM historico h LEFT JOIN usuario u ON u.id = h.id_usuario"
            . " WHERE h.id_pedido = :id_pedido ORDER BY h.criado_em, h.id";
        return $this->getModelsBySql($sql, [":id_pedido" => (int) $idPedido]);
    }

}
