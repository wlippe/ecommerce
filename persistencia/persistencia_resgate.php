<?php

namespace Persistencia;

use Model\ModelPedido;
use Model\ModelResgate;
use Utils\Query;

/**
 * Persistência dos usos dos cupons (E52). Só o insere cria; a situação muda só por liberarPorPedidos e reativarPorPedido.
 * nome, email e pedido_situacao vêm do JOIN da lista do painel (só leitura).
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class PersistenciaResgate extends PersistenciaPadrao {

    // Ordenações da lista do painel: nome público (query "ordem") => coluna. Só estas valem.
    const ORDENS = [
        "idPedido" => "r.id_pedido",
        "nome" => "u.nome",
        "desconto" => "r.desconto",
        "situacao" => "r.situacao",
        "criadoEm" => "r.criado_em"
    ];

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelResgate::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "resgate";
    }

    /** Mapeia as colunas da tabela para as propriedades do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_cupom", "idCupom")->notNull()->foreignKey();
        $this->addColuna("id_pedido", "idPedido")->notNull()->foreignKey();
        $this->addColuna("id_usuario", "idUsuario")->notNull()->foreignKey();
        $this->addColuna("desconto")->notNull();
        $this->addColuna("situacao")->notNull();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        // Vêm do JOIN da lista; não existem na tabela.
        $this->addColuna("nome")->somenteLeitura();
        $this->addColuna("email")->somenteLeitura();
        $this->addColuna("pedido_situacao", "pedidoSituacao")->somenteLeitura();
    }

    /**
     * Usos ativos do cupom (de um cliente, se informado). Com $travar a contagem é uma leitura com trava (FOR UPDATE): lê o
     * que já foi gravado por outras transações (não o retrato da transação) e segura as linhas até o fim. null se deu erro.
     */
    public function contarAtivos($idCupom, $idUsuario, $travar) {
        $sql = "SELECT COUNT(*) AS total FROM resgate WHERE id_cupom = :id_cupom AND situacao = :situacao";
        $parametros = [":id_cupom" => (int) $idCupom, ":situacao" => ModelResgate::SITUACAO_ATIVO];
        if ($idUsuario !== null) {
            $sql .= " AND id_usuario = :id_usuario";
            $parametros[":id_usuario"] = (int) $idUsuario;
        }
        if ($travar) {
            $sql .= " FOR UPDATE";
        }
        $query = new Query();
        $linha = $query->fetch($sql, $parametros);
        if ($linha === null) {
            return null;
        }
        return (int) $linha["total"];
    }

    /**
     * O cupom já foi usado alguma vez (resgate de qualquer situação)? null se deu erro.
     */
    public function isCupomUsado($idCupom) {
        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM resgate WHERE id_cupom = :id_cupom", [":id_cupom" => (int) $idCupom]);
        if ($linha === null) {
            return null;
        }
        return (int) $linha["total"] > 0;
    }

    /**
     * Libera os usos dos pedidos (cancelados ou expirados antes do pagamento), na transação da transição. false se deu erro.
     */
    public function liberarPorPedidos($idsPedido) {
        return $this->mudarSituacao($idsPedido, ModelResgate::SITUACAO_ATIVO, ModelResgate::SITUACAO_LIBERADO);
    }

    /**
     * Pagamento confirmado depois da expiração: o uso liberado do pedido volta a contar (mesmo acima do limite: a compra foi
     * paga). false se deu erro.
     */
    public function reativarPorPedido($idPedido) {
        return $this->mudarSituacao([$idPedido], ModelResgate::SITUACAO_LIBERADO, ModelResgate::SITUACAO_ATIVO);
    }

    /** Troca a situação dos resgates dos pedidos de uma para outra; true se não houve erro. */
    private function mudarSituacao($idsPedido, $de, $para) {
        if (empty($idsPedido)) {
            return true;
        }
        $parametros = $this->getParametrosIds($idsPedido);
        $sql = "UPDATE resgate SET situacao = :para WHERE situacao = :de AND id_pedido IN (" . implode(", ", array_keys($parametros)) . ")";
        $query = new Query();
        return $query->executeUpdate($sql, $parametros + [":para" => (int) $para, ":de" => (int) $de]) !== null;
    }

    /**
     * Uma página dos usos do cupom com o pedido (situação atual: aguardando vencido sai como expirado) e o cliente, do mais
     * recente ao mais antigo (ou na ordem da Pagina), com a busca por nome, e-mail ou número do pedido. null se deu erro.
     */
    public function getPaginaPorCupom($idCupom, $pagina) {
        $pagina->setTotal(0);
        $where = " WHERE r.id_cupom = :id_cupom";
        $parametros = [":id_cupom" => (int) $idCupom];
        if ($pagina->getBusca() !== null) {
            $where .= " AND (u.nome LIKE :busca1 OR u.email LIKE :busca2 OR r.id_pedido = :numero)";
            $termo = $this->getTermoLike($pagina->getBusca());
            $numero = 0;
            if (ctype_digit($pagina->getBusca())) {
                $numero = (int) $pagina->getBusca();
            }
            $parametros += [":busca1" => $termo, ":busca2" => $termo, ":numero" => $numero];
        }
        $from = " FROM resgate r JOIN usuario u ON u.id = r.id_usuario JOIN pedido p ON p.id = r.id_pedido";

        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total" . $from . $where, $parametros);
        if ($linha === null) {
            return null;
        }
        $pagina->setTotal($linha["total"]);

        $sql = "SELECT r.*, u.nome, u.email, CASE WHEN p.situacao = " . ModelPedido::SITUACAO_AGUARDANDO . " AND p.expira_em <= NOW()"
            . " THEN " . ModelPedido::SITUACAO_EXPIRADO . " ELSE p.situacao END AS pedido_situacao" . $from . $where
            . $this->getSqlOrdem($pagina, self::ORDENS, "r.id DESC", "r.id DESC")
            . $this->getSqlLimite();
        return $this->getModelsBySql($sql, $parametros + $this->getParametrosLimite($pagina));
    }

}
