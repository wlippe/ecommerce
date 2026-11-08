<?php

namespace Persistencia;

use Model\ModelPedido;

/**
 * Persistência dos pedidos. O pedido é gravado uma vez (insere) e nunca regravado inteiro: mudanças de situação (E13)
 * serão transições condicionais (UPDATE ... WHERE situacao = ...), nunca o altera.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class PersistenciaPedido extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelPedido::class;
    }

    public function getTable() {
        return "pedido";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_usuario", "idUsuario")->notNull()->foreignKey();
        $this->addColuna("situacao")->notNull();
        $this->addColuna("pagamento")->notNull();
        $this->addColuna("id_recebimento", "idRecebimento")->foreignKey();
        $this->addColuna("recebimento")->notNull();
        $this->addColuna("instrucoes");
        $this->addColuna("pix_titular", "pixTitular");
        $this->addColuna("pix_tipo", "pixTipo");
        $this->addColuna("pix_chave", "pixChave");
        $this->addColuna("pix_banco", "pixBanco");
        $this->addColuna("chave")->notNull();
        $this->addColuna("nome")->notNull();
        $this->addColuna("email")->notNull();
        $this->addColuna("telefone")->notNull();
        $this->addColuna("cpf")->notNull();
        $this->addColuna("cep");
        $this->addColuna("logradouro");
        $this->addColuna("numero");
        $this->addColuna("complemento");
        $this->addColuna("bairro");
        $this->addColuna("cidade");
        $this->addColuna("uf");
        $this->addColuna("id_transportadora", "idTransportadora")->foreignKey();
        $this->addColuna("transportadora")->notNull();
        $this->addColuna("servico")->notNull();
        $this->addColuna("prazo")->notNull();
        $this->addColuna("retirada")->notNull();
        $this->addColuna("local_retirada", "localRetirada");
        $this->addColuna("subtotal_bruto", "subtotalBruto")->notNull();
        $this->addColuna("desconto")->notNull();
        $this->addColuna("frete")->notNull();
        $this->addColuna("total")->notNull();
        $this->addColuna("expira_em", "expiraEm")->notNull();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
    }

    /**
     * O pedido do cliente com a chave de idempotência informada, ou null (confira isErro).
     */
    public function getByUsuarioChave($idUsuario, $chave) {
        $sql = "SELECT * FROM pedido WHERE id_usuario = :id_usuario AND chave = :chave";
        return $this->getModelBySql($sql, [":id_usuario" => (int) $idUsuario, ":chave" => (string) $chave]);
    }

    /**
     * O pedido pelo id, só se for do cliente informado (pedido de outro cliente fica igual a inexistente); null se não
     * encontrou (confira isErro).
     */
    public function getByUsuarioId($idUsuario, $id) {
        $sql = "SELECT * FROM pedido WHERE id = :id AND id_usuario = :id_usuario";
        return $this->getModelBySql($sql, [":id" => (int) $id, ":id_usuario" => (int) $idUsuario]);
    }

    /**
     * Pedidos do cliente, do mais novo para o mais antigo ([] se nenhum), ou null se deu erro.
     */
    public function getByUsuario($idUsuario) {
        $sql = "SELECT * FROM pedido WHERE id_usuario = :id_usuario ORDER BY criado_em DESC, id DESC";
        return $this->getModelsBySql($sql, [":id_usuario" => (int) $idUsuario]);
    }

    /**
     * Preenche os itens de cada pedido com uma consulta só. Devolve null se a lista veio null ou se deu erro no banco.
     */
    public function carregarItens($pedidos) {
        if ($pedidos === null) {
            return null;
        }
        $ids = [];
        foreach ($pedidos as $pedido) {
            $ids[] = (int) $pedido->getId();
        }
        $persistenciaItem = new PersistenciaItem();
        $itens = $persistenciaItem->getAgrupadosPorPedido($ids);
        if ($itens === null) {
            return null;
        }
        foreach ($pedidos as $pedido) {
            $pedido->setItens([]);
            if (isset($itens[(int) $pedido->getId()])) {
                $pedido->setItens($itens[(int) $pedido->getId()]);
            }
        }
        return $pedidos;
    }

}
