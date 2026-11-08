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

    // Ordenações da lista do painel: nome público (query "ordem") => coluna. Só estas valem.
    const ORDENS = [
        "criadoEm" => "criado_em",
        "idPedido" => "id_pedido",
        "eventoTexto" => "evento",
        "email" => "email",
        "situacao" => "situacao",
        "tentativas" => "tentativas"
    ];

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
     * Uma página das notificações das situações informadas (lista de ModelNotificacao::SITUACAO_*), com a busca (e-mail,
     * assunto ou número do pedido) e a ordem da Pagina (padrão: da mais nova para a mais antiga). Preenche o total da
     * Pagina com um COUNT à parte; [] se nenhuma, null se deu erro.
     */
    public function getPagina($situacoes, $pagina) {
        $pagina->setTotal(0);
        if (empty($situacoes)) {
            return [];
        }
        $nomes = [];
        $parametros = [];
        foreach (array_values($situacoes) as $indice => $situacao) {
            $nome = ":situacao" . $indice;
            $nomes[] = $nome;
            $parametros[$nome] = (int) $situacao;
        }
        $where = " WHERE situacao IN (" . implode(", ", $nomes) . ")";
        if ($pagina->getBusca() !== null) {
            $where .= " AND (email LIKE :busca1 OR assunto LIKE :busca2 OR id_pedido = :idPedido)";
            $termo = $this->getTermoLike($pagina->getBusca());
            $parametros[":busca1"] = $termo;
            $parametros[":busca2"] = $termo;
            $idPedido = null;
            if (ctype_digit($pagina->getBusca()) && strlen($pagina->getBusca()) <= 9) {
                $idPedido = (int) $pagina->getBusca();
            }
            $parametros[":idPedido"] = $idPedido;
        }

        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM notificacao" . $where, $parametros);
        if ($linha === null) {
            return null;
        }
        $pagina->setTotal($linha["total"]);

        $sql = "SELECT * FROM notificacao" . $where
            . $this->getSqlOrdem($pagina, self::ORDENS, "criado_em DESC, id DESC", "id DESC")
            . $this->getSqlLimite();
        return $this->getModelsBySql($sql, $parametros + $this->getParametrosLimite($pagina));
    }

    /**
     * Notificações do pedido, da mais antiga para a mais nova ([] se nenhuma), ou null se deu erro.
     */
    public function getByPedido($idPedido) {
        $sql = "SELECT * FROM notificacao WHERE id_pedido = :id_pedido ORDER BY criado_em, id";
        return $this->getModelsBySql($sql, [":id_pedido" => (int) $idPedido]);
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
