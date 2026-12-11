<?php

namespace Persistencia;

use Model\ModelDuvida;
use Utils\Query;

/**
 * Persistência das dúvidas dos clientes sobre os produtos (E58). Nada é apagado; a moderação do painel (parte seguinte) muda a
 * situação e a resposta por UPDATE condicional.
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class PersistenciaDuvida extends PersistenciaPadrao {

    // Colunas lidas com o JOIN (produto e usuário), iguais em todas as consultas.
    const SQL_COLUNAS = "d.*, p.nome AS produto, u.nome AS nome, u.email AS email, u.excluido_em AS excluido, r.nome AS respondente";
    const SQL_DE = " FROM duvida d INNER JOIN produto p ON p.id = d.id_produto INNER JOIN usuario u ON u.id = d.id_usuario LEFT JOIN usuario r ON r.id = d.id_respondente";

    // Ordenações da lista do painel: nome público (query "ordem") => coluna. Só estas valem.
    const ORDENS = [
        "produto" => "p.nome",
        "cliente" => "u.nome",
        "situacao" => "d.situacao",
        "criadoEm" => "d.criado_em",
        "respondidoEm" => "d.respondido_em"
    ];

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelDuvida::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "duvida";
    }

    /** Liga cada coluna da tabela à propriedade do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_produto", "idProduto")->notNull()->foreignKey();
        $this->addColuna("id_usuario", "idUsuario")->notNull()->foreignKey();
        $this->addColuna("pergunta")->notNull();
        $this->addColuna("resposta");
        $this->addColuna("id_respondente", "idRespondente")->foreignKey();
        $this->addColuna("situacao")->notNull();
        $this->addColuna("respondido_em", "respondidoEm")->somenteLeitura();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
        // Lidas só pelo JOIN das consultas (produto e usuário).
        $this->addColuna("produto")->somenteLeitura();
        $this->addColuna("nome")->somenteLeitura();
        $this->addColuna("email")->somenteLeitura();
        $this->addColuna("excluido")->somenteLeitura();
        $this->addColuna("respondente")->somenteLeitura();
    }

    /**
     * Uma dúvida com os dados do JOIN (produto e cliente), ou null se não existe ou deu erro (confira isErro()).
     */
    public function getDetalhe($id) {
        $duvidas = $this->getModelsBySql("SELECT " . self::SQL_COLUNAS . self::SQL_DE . " WHERE d.id = :id", [":id" => (int) $id]);
        if ($duvidas === null || empty($duvidas)) {
            return null;
        }
        return $duvidas[0];
    }

    /**
     * Uma página das dúvidas publicadas do produto, da mais recente para a mais antiga, na visão pública. Preenche o total da
     * Pagina; null se deu erro.
     */
    public function getPublicas($idProduto, $pagina) {
        $pagina->setTotal(0);
        $parametros = [":id_produto" => (int) $idProduto, ":situacao" => ModelDuvida::SITUACAO_PUBLICADA];
        $where = " WHERE d.id_produto = :id_produto AND d.situacao = :situacao";
        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total" . self::SQL_DE . $where, $parametros);
        if ($linha === null) {
            return null;
        }
        $pagina->setTotal($linha["total"]);

        $sql = "SELECT " . self::SQL_COLUNAS . self::SQL_DE . $where . " ORDER BY d.criado_em DESC, d.id DESC" . $this->getSqlLimite();
        $duvidas = $this->getModelsBySql($sql, $parametros + $this->getParametrosLimite($pagina));
        if ($duvidas === null) {
            return null;
        }
        foreach ($duvidas as $duvida) {
            $duvida->setVisao(ModelDuvida::VISAO_PUBLICA);
        }
        return $duvidas;
    }

    /**
     * As dúvidas do cliente naquele produto (qualquer situação), da mais recente para a mais antiga; null se deu erro.
     */
    public function getByUsuarioProduto($idUsuario, $idProduto) {
        return $this->getModelsBySql("SELECT " . self::SQL_COLUNAS . self::SQL_DE . " WHERE d.id_usuario = :id_usuario AND d.id_produto = :id_produto ORDER BY d.criado_em DESC, d.id DESC",
            [":id_usuario" => (int) $idUsuario, ":id_produto" => (int) $idProduto]);
    }

    /**
     * Todas as dúvidas do cliente, com o produto, da mais antiga para a mais nova, para o "Baixar meus dados" (LGPD); null se deu erro.
     */
    public function getByUsuario($idUsuario) {
        return $this->getModelsBySql("SELECT " . self::SQL_COLUNAS . self::SQL_DE . " WHERE d.id_usuario = :id_usuario ORDER BY d.criado_em, d.id", [":id_usuario" => (int) $idUsuario]);
    }

    /**
     * Quantas dúvidas do cliente ainda aguardam resposta, ou null se deu erro.
     */
    public function contarPendentes($idUsuario) {
        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM duvida WHERE id_usuario = :id_usuario AND situacao = :pendente",
            [":id_usuario" => (int) $idUsuario, ":pendente" => ModelDuvida::SITUACAO_PENDENTE]);
        if ($linha === null) {
            return null;
        }
        return (int) $linha["total"];
    }

    /**
     * Trava a linha do cliente (FOR UPDATE) para o limite de pendentes valer com requisições juntas. Dentro de transação; false se
     * o cliente não existe ou deu erro.
     */
    public function bloquearUsuario($idUsuario) {
        $query = new Query();
        $linha = $query->fetch("SELECT id FROM usuario WHERE id = :id FOR UPDATE", [":id" => (int) $idUsuario]);
        return $linha !== null;
    }

    /**
     * Uma página da moderação do painel: situacao (1 a 3, ou null = todas), busca por produto, pergunta ou nome do cliente e a ordem da
     * Pagina (padrão: pendentes primeiro, da mais antiga). Preenche o total e devolve na visão do painel; null se deu erro.
     */
    public function getPagina($pagina, $situacao) {
        $pagina->setTotal(0);
        $condicoes = [];
        $parametros = [];
        if ($situacao !== null) {
            $condicoes[] = "d.situacao = :situacao";
            $parametros[":situacao"] = (int) $situacao;
        }
        if ($pagina->getBusca() !== null) {
            $condicoes[] = "(p.nome LIKE :busca1 OR d.pergunta LIKE :busca2 OR u.nome LIKE :busca3)";
            $termo = $this->getTermoLike($pagina->getBusca());
            $parametros[":busca1"] = $termo;
            $parametros[":busca2"] = $termo;
            $parametros[":busca3"] = $termo;
        }
        $where = "";
        if (!empty($condicoes)) {
            $where = " WHERE " . implode(" AND ", $condicoes);
        }

        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total" . self::SQL_DE . $where, $parametros);
        if ($linha === null) {
            return null;
        }
        $pagina->setTotal($linha["total"]);

        $sql = "SELECT " . self::SQL_COLUNAS . self::SQL_DE . $where
            . $this->getSqlOrdem($pagina, self::ORDENS, "(d.situacao = 1) DESC, d.criado_em, d.id", "d.id")
            . $this->getSqlLimite();
        $duvidas = $this->getModelsBySql($sql, $parametros + $this->getParametrosLimite($pagina));
        if ($duvidas === null) {
            return null;
        }
        foreach ($duvidas as $duvida) {
            $duvida->setVisao(ModelDuvida::VISAO_PAINEL);
        }
        return $duvidas;
    }

    /**
     * Trava a dúvida (FOR UPDATE) e a devolve sem o JOIN; null se não existe ou deu erro (confira isErro()). Dentro de transação.
     */
    public function bloquearPorId($id) {
        return $this->getModelBySql("SELECT * FROM duvida WHERE id = :id FOR UPDATE", [":id" => (int) $id]);
    }

    /**
     * Resposta da loja: leva a dúvida da situação lida (pendente ou publicada) para publicada com a resposta e o respondente; a hora
     * da primeira resposta se mantém. UPDATE condicional pela situação lida: 1 gravou, 0 mudou, null erro.
     */
    public function responder($lida, $resposta, $idRespondente) {
        $query = new Query();
        return $query->executeUpdate("UPDATE duvida SET resposta = :resposta, id_respondente = :respondente, situacao = :publicada, respondido_em = COALESCE(respondido_em, NOW()) WHERE id = :id AND situacao = :lida",
            [":resposta" => $resposta, ":respondente" => (int) $idRespondente, ":publicada" => ModelDuvida::SITUACAO_PUBLICADA, ":id" => (int) $lida->getId(), ":lida" => (int) $lida->getSituacao()]);
    }

    /**
     * Recusa: leva a dúvida da situação lida (pendente ou publicada) para recusada (some da loja). UPDATE condicional pela situação
     * lida: 1 mudou, 0 mudou antes, null erro.
     */
    public function recusar($lida) {
        $query = new Query();
        return $query->executeUpdate("UPDATE duvida SET situacao = :recusada WHERE id = :id AND situacao = :lida",
            [":recusada" => ModelDuvida::SITUACAO_RECUSADA, ":id" => (int) $lida->getId(), ":lida" => (int) $lida->getSituacao()]);
    }

}
