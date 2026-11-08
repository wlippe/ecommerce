<?php

namespace Persistencia;

use Model\ModelPedido;
use Model\ModelReserva;
use Utils\Query;

/**
 * Persistência das reservas de estoque dos pedidos aguardando pagamento.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class PersistenciaReserva extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelReserva::class;
    }

    public function getTable() {
        return "reserva";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_pedido", "idPedido")->notNull()->foreignKey();
        $this->addColuna("id_variacao", "idVariacao")->notNull()->foreignKey();
        $this->addColuna("quantidade")->notNull();
        $this->addColuna("expira_em", "expiraEm")->notNull();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
    }

    /**
     * Unidades reservadas agora por variação (id da variação => soma), numa consulta agregada: só reservas não vencidas
     * (expira_em > NOW() do banco) de pedidos ainda aguardando pagamento. Variação sem reserva fica fora do mapa; null se
     * deu erro. Leitura sem trava: quem decide estoque chama depois de travar as variações (FOR UPDATE). $idPedidoIgnorado
     * deixa de fora as reservas desse pedido (o pagamento confere o disponível para ele mesmo).
     */
    public function getReservadoPorVariacao($idsVariacao, $idPedidoIgnorado = null) {
        $mapa = [];
        if (empty($idsVariacao)) {
            return $mapa;
        }
        $parametros = $this->getParametrosIds($idsVariacao);
        $sql = "SELECT r.id_variacao, SUM(r.quantidade) AS reservado FROM reserva r"
            . " INNER JOIN pedido p ON p.id = r.id_pedido"
            . " WHERE r.id_variacao IN (" . implode(", ", array_keys($parametros)) . ")"
            . " AND r.expira_em > NOW() AND p.situacao = :situacao AND r.id_pedido <> :ignorado"
            . " GROUP BY r.id_variacao";
        $parametros[":situacao"] = ModelPedido::SITUACAO_AGUARDANDO;
        $parametros[":ignorado"] = (int) $idPedidoIgnorado;
        $query = new Query();
        $linhas = $query->fetchAll($sql, $parametros);
        if ($linhas === null) {
            return null;
        }
        foreach ($linhas as $linha) {
            $mapa[(int) $linha["id_variacao"]] = (int) $linha["reservado"];
        }
        return $mapa;
    }

    /**
     * Apaga as reservas dos pedidos informados (pagamento, cancelamento e expiração, na transação da mudança). true se deu certo.
     */
    public function removerPorPedidos($idsPedido) {
        if (empty($idsPedido)) {
            return true;
        }
        $parametros = $this->getParametrosIds($idsPedido);
        $sql = "DELETE FROM reserva WHERE id_pedido IN (" . implode(", ", array_keys($parametros)) . ")";
        $query = new Query();
        return $query->executeUpdate($sql, $parametros) !== null;
    }

    /**
     * Quantas reservas (de qualquer situação, vencidas ou não) existem nas variações do produto; null se deu erro.
     */
    public function contarPorProduto($idProduto) {
        $sql = "SELECT COUNT(*) AS total FROM reserva WHERE id_variacao IN (SELECT id FROM variacao WHERE id_produto = :id_produto)";
        return $this->contar($sql, [":id_produto" => (int) $idProduto]);
    }

    /**
     * Quantas reservas (de qualquer situação, vencidas ou não) existem na variação; null se deu erro.
     */
    public function contarPorVariacao($idVariacao) {
        $sql = "SELECT COUNT(*) AS total FROM reserva WHERE id_variacao = :id_variacao";
        return $this->contar($sql, [":id_variacao" => (int) $idVariacao]);
    }

    private function contar($sql, $parametros) {
        $query = new Query();
        $linha = $query->fetch($sql, $parametros);
        if ($linha === null) {
            return null;
        }
        return (int) $linha["total"];
    }

}
