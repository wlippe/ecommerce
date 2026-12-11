<?php

namespace Persistencia;

use Model\ModelDevolucao;
use Model\ModelEstoque;
use Model\ModelGrupo;
use Model\ModelMotivo;
use Model\ModelRetorno;
use Utils\Query;

/**
 * Persistência das devoluções e trocas. A devolução é inserida uma vez (uma por pedido) e depois só muda de situação, de valor
 * a estornar e de estorno por transição condicional (transicionar, transicionarEstorno): nunca pelo altera, que regravaria a linha
 * inteira.
 * @author Walter Felipe Bachmann
 * @since 09/11/2026
 */
class PersistenciaDevolucao extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelDevolucao::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "devolucao";
    }

    /** Liga cada coluna da tabela à propriedade do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_pedido", "idPedido")->notNull()->foreignKey();
        $this->addColuna("id_usuario", "idUsuario")->notNull()->foreignKey();
        $this->addColuna("protocolo")->notNull();
        $this->addColuna("tipo")->notNull();
        $this->addColuna("categoria")->notNull();
        $this->addColuna("motivo");
        $this->addColuna("situacao")->notNull();
        $this->addColuna("observacao");
        $this->addColuna("valor_estornar", "valorEstornar")->somenteLeitura();
        $this->addColuna("valor_estornado", "valorEstornado")->somenteLeitura();
        $this->addColuna("estorno")->somenteLeitura();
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
     * Relatório das devoluções criadas de $de a $ate: total, por situação, motivos recentes e peças compradas x devolvidas ao
     * estoque. $condicaoPagos e $parametros vêm da PersistenciaPedido (pedidos pagos do período); null se deu erro.
     */
    public function getRetorno($de, $ate, $condicaoPagos, $parametros) {
        $periodo = " d.criado_em >= :de AND d.criado_em < DATE_ADD(:ate, INTERVAL 1 DAY)";
        $parametrosPeriodo = [":de" => $de, ":ate" => $ate];
        $query = new Query();
        $situacoes = $query->fetchAll("SELECT d.situacao, COUNT(*) AS quantidade FROM devolucao d WHERE" . $periodo
            . " GROUP BY d.situacao ORDER BY d.situacao", $parametrosPeriodo);
        $vazios = $query->fetch("SELECT COUNT(*) AS total FROM devolucao d WHERE" . $periodo
            . " AND (d.motivo IS NULL OR TRIM(d.motivo) = '')", $parametrosPeriodo);
        $motivos = $query->fetchAll("SELECT d.criado_em, d.situacao, d.motivo FROM devolucao d WHERE" . $periodo
            . " AND d.motivo IS NOT NULL AND TRIM(d.motivo) <> '' ORDER BY d.criado_em DESC, d.id DESC LIMIT 10", $parametrosPeriodo);
        $pagos = $query->fetch("SELECT COUNT(*) AS total FROM pedido p WHERE " . $condicaoPagos, $parametros);
        $avaliadas = $query->fetch("SELECT COUNT(*) AS avaliadas, COALESCE(SUM(c.comprada), 0) AS comprada,"
            . " COALESCE(SUM(LEAST(COALESCE(e.voltou, 0), c.comprada)), 0) AS voltou FROM devolucao d"
            . " INNER JOIN (SELECT id_pedido, SUM(quantidade) AS comprada FROM item GROUP BY id_pedido) c ON c.id_pedido = d.id_pedido"
            . " LEFT JOIN (SELECT id_pedido, SUM(quantidade) AS voltou FROM estoque WHERE tipo = " . ModelEstoque::TIPO_ENTRADA
            . " AND id_pedido IS NOT NULL GROUP BY id_pedido) e ON e.id_pedido = d.id_pedido"
            . " WHERE d.situacao = " . ModelDevolucao::SITUACAO_CONCLUIDA . " AND" . $periodo, $parametrosPeriodo);
        if ($situacoes === null || $vazios === null || $motivos === null || $pagos === null || $avaliadas === null) {
            return null;
        }

        $retorno = new ModelRetorno();
        $abertas = 0;
        $grupos = [];
        foreach ($situacoes as $linha) {
            $abertas += (int) $linha["quantidade"];
            $grupo = new ModelGrupo();
            $grupo->setNome(ModelDevolucao::SITUACOES[(int) $linha["situacao"]])->setQuantidade($linha["quantidade"]);
            $grupos[] = $grupo;
        }
        $lista = [];
        foreach ($motivos as $linha) {
            $motivo = new ModelMotivo();
            $motivo->setData($linha["criado_em"])->setSituacao($linha["situacao"])->setTexto($linha["motivo"]);
            $lista[] = $motivo;
        }
        $retorno->setDe($de)->setAte($ate)->setAbertas($abertas)->setPedidosPagos($pagos["total"])->setSituacoes($grupos);
        $retorno->setSemMotivo($vazios["total"])->setMotivos($lista);
        $retorno->setAvaliadas($avaliadas["avaliadas"])->setComprado($avaliadas["comprada"])->setVoltaram($avaliadas["voltou"]);
        return $retorno;
    }

    /**
     * Grava o andamento do estorno da devolução (E45): estorno e valor já estornado de $novo, só se o estorno ainda estiver como
     * em $atual (NULL conta como igual a NULL). 1 = mudou; 0 = mudou antes; null se deu erro.
     */
    public function transicionarEstorno($atual, $novo) {
        $sql = "UPDATE devolucao SET estorno = :estorno, valor_estornado = :valor_estornado"
            . " WHERE id = :id AND estorno <=> :estorno_lido";
        $query = new Query();
        $estorno = null;
        if ($novo->getEstorno() !== null) {
            $estorno = (int) $novo->getEstorno();
        }
        $lido = null;
        if ($atual->getEstorno() !== null) {
            $lido = (int) $atual->getEstorno();
        }
        return $query->executeUpdate($sql, [
            ":estorno" => $estorno,
            ":valor_estornado" => $novo->getValorEstornado(),
            ":id" => (int) $atual->getId(),
            ":estorno_lido" => $lido
        ]);
    }

    /**
     * Grava a transição: situação, observação e valor a estornar de $novo, só se a devolução ainda estiver na situação lida em $atual. Devolve as
     * linhas encontradas (1 = mudou; 0 = mudou antes) ou null se deu erro. Motivo e protocolo nunca são regravados.
     */
    public function transicionar($atual, $novo) {
        $sql = "UPDATE devolucao SET situacao = :situacao, observacao = :observacao, valor_estornar = :valor_estornar"
            . " WHERE id = :id AND situacao = :situacao_lida";
        $query = new Query();
        return $query->executeUpdate($sql, [
            ":situacao" => (int) $novo->getSituacao(),
            ":observacao" => $novo->getObservacao(),
            ":valor_estornar" => $novo->getValorEstornar(),
            ":id" => (int) $atual->getId(),
            ":situacao_lida" => (int) $atual->getSituacao()
        ]);
    }

}
