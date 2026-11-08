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
     * deu erro. Leitura sem trava: quem decide estoque chama depois de travar as variações (FOR UPDATE).
     */
    public function getReservadoPorVariacao($idsVariacao) {
        $mapa = [];
        if (empty($idsVariacao)) {
            return $mapa;
        }
        $parametros = $this->getParametrosIds($idsVariacao);
        $sql = "SELECT r.id_variacao, SUM(r.quantidade) AS reservado FROM reserva r"
            . " INNER JOIN pedido p ON p.id = r.id_pedido"
            . " WHERE r.id_variacao IN (" . implode(", ", array_keys($parametros)) . ")"
            . " AND r.expira_em > NOW() AND p.situacao = :situacao"
            . " GROUP BY r.id_variacao";
        $parametros[":situacao"] = ModelPedido::SITUACAO_AGUARDANDO;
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

}
