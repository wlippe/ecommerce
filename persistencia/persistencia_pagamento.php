<?php

namespace Persistencia;

use Model\ModelPagamento;
use Utils\Log;
use Utils\Query;

/**
 * Persistência das cobranças do PIX automático e do cartão. A linha é inserida na transação do pedido (ou da nova tentativa de
 * cartão) e depois só muda por UPDATE condicional pela situação lida (transicionar, encerrarPorPedidos, transicionarEstorno):
 * nunca o altera.
 * @author Walter Felipe Bachmann
 * @since 29/11/2026
 */
class PersistenciaPagamento extends PersistenciaPadrao {

    // Ordenações do histórico de transações do painel: nome público (query "ordem") => coluna. Só estas valem.
    const ORDENS = [
        "criadoEm" => "pg.criado_em",
        "atualizadoEm" => "pg.atualizado_em",
        "idPedido" => "pg.id_pedido",
        "comprador" => "p.nome",
        "valor" => "pg.valor",
        "situacao" => "pg.situacao"
    ];

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelPagamento::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "pagamento";
    }

    /** Mapeia as colunas da tabela para as propriedades do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_pedido", "idPedido")->notNull()->foreignKey();
        $this->addColuna("provedor")->notNull();
        $this->addColuna("externo");
        $this->addColuna("idempotencia")->notNull();
        $this->addColuna("situacao")->notNull();
        $this->addColuna("valor")->notNull();
        $this->addColuna("copia_cola", "copiaCola");
        $this->addColuna("bandeira");
        $this->addColuna("parcelas");
        $this->addColuna("final_cartao", "finalCartao");
        $this->addColuna("motivo");
        $this->addColuna("expira_em", "expiraEm")->notNull();
        $this->addColuna("consultado_em", "consultadoEm")->somenteLeitura();
        $this->addColuna("estorno_situacao", "estornoSituacao")->somenteLeitura();
        $this->addColuna("estorno_solicitado_em", "estornoSolicitadoEm")->somenteLeitura();
        $this->addColuna("estornado_em", "estornadoEm")->somenteLeitura();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
        $this->addColuna("comprador")->somenteLeitura();
    }

    /**
     * Uma página do histórico de transações (todas as cobranças, com o nome do comprador), com a busca (número exato do pedido
     * ou nome do comprador), o filtro de situação (ModelPagamento::SITUACAO_*, null = todas) e a ordem da Pagina (padrão: da
     * mais nova para a mais antiga). Preenche o total da Pagina com um COUNT à parte; [] se nenhuma, null se deu erro.
     */
    public function getPagina($situacao, $pagina) {
        $pagina->setTotal(0);
        $where = " WHERE 1 = 1";
        $parametros = [];
        if ($situacao !== null) {
            $where .= " AND pg.situacao = :situacao";
            $parametros[":situacao"] = (int) $situacao;
        }
        if ($pagina->getBusca() !== null) {
            $where .= " AND (p.nome LIKE :busca OR pg.id_pedido = :idPedido)";
            $parametros[":busca"] = $this->getTermoLike($pagina->getBusca());
            $idPedido = null;
            if (ctype_digit($pagina->getBusca()) && strlen($pagina->getBusca()) <= 9) {
                $idPedido = (int) $pagina->getBusca();
            }
            $parametros[":idPedido"] = $idPedido;
        }

        $juncao = " FROM pagamento pg INNER JOIN pedido p ON p.id = pg.id_pedido";
        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total" . $juncao . $where, $parametros);
        if ($linha === null) {
            return null;
        }
        $pagina->setTotal($linha["total"]);

        $sql = "SELECT pg.*, p.nome AS comprador" . $juncao . $where
            . $this->getSqlOrdem($pagina, self::ORDENS, "pg.criado_em DESC, pg.id DESC", "pg.id DESC")
            . $this->getSqlLimite();
        $modelos = $this->getModelsBySql($sql, $parametros + $this->getParametrosLimite($pagina));
        if ($modelos === null) {
            return null;
        }
        foreach ($modelos as $modelo) {
            $modelo->setLista(true);
        }
        return $modelos;
    }

    /**
     * Recusado: a linha só muda pela situação lida (transicionar).
     */
    public function altera($model) {
        Log::erro("Tentativa de alterar uma cobrança do PIX pelo altera.");
        return false;
    }

    /**
     * A cobrança mais recente do pedido, ou null (confira isErro).
     */
    public function getByPedido($idPedido) {
        $sql = "SELECT * FROM pagamento WHERE id_pedido = :id_pedido ORDER BY id DESC LIMIT 1";
        return $this->getModelBySql($sql, [":id_pedido" => (int) $idPedido]);
    }

    /**
     * A cobrança do provedor com o id da order informado (a comparação ignora maiúsculas: o webhook manda o id em minúsculas),
     * ou null (confira isErro).
     */
    public function getByExterno($provedor, $externo) {
        $sql = "SELECT * FROM pagamento WHERE provedor = :provedor AND externo = :externo";
        return $this->getModelBySql($sql, [":provedor" => (int) $provedor, ":externo" => (string) $externo]);
    }

    /**
     * Cobranças ainda ativas e já criadas no provedor (com o id da order) dos pedidos: lidas na transação que os expira ou
     * cancela, para cancelar as orders lá depois do commit. null se deu erro.
     */
    public function getAtivasComExterno($idsPedido) {
        if (empty($idsPedido)) {
            return [];
        }
        $parametros = $this->getParametrosIds($idsPedido);
        $pedidos = array_keys($parametros);
        $ativas = [];
        foreach (ModelPagamento::SITUACOES_ATIVAS as $indice => $ativa) {
            $ativas[] = ":ativa" . $indice;
            $parametros[":ativa" . $indice] = $ativa;
        }
        $sql = "SELECT * FROM pagamento WHERE id_pedido IN (" . implode(", ", $pedidos) . ")"
            . " AND situacao IN (" . implode(", ", $ativas) . ") AND externo IS NOT NULL";
        return $this->getModelsBySql($sql, $parametros);
    }

    /**
     * Reserva uma consulta ao provedor: grava consultado_em = agora só se a última foi há mais de $segundos (ou nunca), então
     * várias telas abertas fazem no máximo uma chamada por intervalo. Devolve 1 (reservou), 0 (consultada há pouco) ou null
     * se deu erro.
     */
    public function reservarConsulta($id, $segundos) {
        $sql = "UPDATE pagamento SET consultado_em = NOW() WHERE id = :id"
            . " AND (consultado_em IS NULL OR consultado_em <= NOW() - INTERVAL :segundos SECOND)";
        $query = new Query();
        return $query->executeUpdate($sql, [":id" => (int) $id, ":segundos" => (int) $segundos]);
    }

    /**
     * Grava a nova situação, o id no provedor, o copia e cola e o motivo da recusa (cartão) de $novo só se a linha ainda estiver
     * na situação lida em $atual. Devolve as linhas encontradas (1 = mudou; 0 = outra requisição mudou antes) ou null se deu erro.
     */
    public function transicionar($atual, $novo) {
        $sql = "UPDATE pagamento SET situacao = :situacao, externo = :externo, copia_cola = :copia_cola, motivo = :motivo"
            . " WHERE id = :id AND situacao = :situacao_lida";
        $query = new Query();
        return $query->executeUpdate($sql, [
            ":situacao" => (int) $novo->getSituacao(),
            ":externo" => $novo->getExterno(),
            ":copia_cola" => $novo->getCopiaCola(),
            ":motivo" => $novo->getMotivo(),
            ":id" => (int) $atual->getId(),
            ":situacao_lida" => (int) $atual->getSituacao()
        ]);
    }

    /**
     * Grava o id da order numa cobrança que ainda não o tem (a resposta da criação chegou depois de a cobrança ser encerrada, ou
     * se perdeu e veio pelo webhook), sem mudar a situação. Devolve as linhas encontradas (1 = gravou; 0 = já tinha) ou null.
     */
    public function gravarExterno($id, $externo) {
        $sql = "UPDATE pagamento SET externo = :externo WHERE id = :id AND externo IS NULL";
        $query = new Query();
        return $query->executeUpdate($sql, [":externo" => (string) $externo, ":id" => (int) $id]);
    }

    /**
     * Estorno (E26): grava a situação $situacao (ModelPagamento::ESTORNO_*) só se a cobrança ainda estiver aprovada e com o
     * estorno lido em $atual (NULL = nenhum). Solicitando grava a hora do pedido; estornado, a da confirmação. Devolve as linhas
     * encontradas (1 = mudou; 0 = outra requisição mudou antes) ou null se deu erro.
     */
    public function transicionarEstorno($atual, $situacao) {
        $sql = "UPDATE pagamento SET estorno_situacao = :situacao,"
            . " estorno_solicitado_em = CASE WHEN :solicitando = 1 THEN NOW() ELSE estorno_solicitado_em END,"
            . " estornado_em = CASE WHEN :estornado = 1 THEN NOW() ELSE estornado_em END"
            . " WHERE id = :id AND situacao = :aprovado AND estorno_situacao <=> :lida";
        $lida = null;
        if ($atual->getEstornoSituacao() !== null) {
            $lida = (int) $atual->getEstornoSituacao();
        }
        $solicitando = 0;
        if ((int) $situacao === ModelPagamento::ESTORNO_SOLICITANDO) {
            $solicitando = 1;
        }
        $estornado = 0;
        if ((int) $situacao === ModelPagamento::ESTORNO_ESTORNADO) {
            $estornado = 1;
        }
        $query = new Query();
        return $query->executeUpdate($sql, [
            ":situacao" => (int) $situacao,
            ":solicitando" => $solicitando,
            ":estornado" => $estornado,
            ":id" => (int) $atual->getId(),
            ":aprovado" => ModelPagamento::SITUACAO_APROVADO,
            ":lida" => $lida
        ]);
    }

    /**
     * Na transação que expira ou cancela os pedidos: as cobranças ainda ativas deles passam para $situacao (expirado ou
     * cancelado). true se gravou (inclusive sem nenhuma linha).
     */
    public function encerrarPorPedidos($idsPedido, $situacao) {
        if (empty($idsPedido)) {
            return true;
        }
        $parametros = $this->getParametrosIds($idsPedido);
        $pedidos = array_keys($parametros);
        $ativas = [];
        foreach (ModelPagamento::SITUACOES_ATIVAS as $indice => $ativa) {
            $ativas[] = ":ativa" . $indice;
            $parametros[":ativa" . $indice] = $ativa;
        }
        $sql = "UPDATE pagamento SET situacao = :situacao WHERE id_pedido IN (" . implode(", ", $pedidos) . ")"
            . " AND situacao IN (" . implode(", ", $ativas) . ")";
        $parametros[":situacao"] = (int) $situacao;
        $query = new Query();
        return $query->executeUpdate($sql, $parametros) !== null;
    }

}
