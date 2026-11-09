<?php

namespace Persistencia;

use Model\ModelAuditoria;
use Utils\Log;
use Utils\Query;

/**
 * Persistência da auditoria do painel. O registro é imutável: só se insere (na transação da mudança auditada); altera e
 * delete são recusados aqui e a aplicação nunca emite UPDATE nem DELETE nesta tabela.
 * @author Walter Felipe Bachmann
 * @since 09/11/2026
 */
class PersistenciaAuditoria extends PersistenciaPadrao {

    // Ordenações da lista do painel: nome público (query "ordem") => coluna. Só estas valem.
    const ORDENS = [
        "criadoEm" => "a.criado_em",
        "autor" => "u.nome",
        "acaoTexto" => "a.acao",
        "entidade" => "a.entidade",
        "ip" => "a.ip"
    ];

    public function getModelClass() {
        return ModelAuditoria::class;
    }

    public function getTable() {
        return "auditoria";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_usuario", "idUsuario")->foreignKey();
        $this->addColuna("acao")->notNull();
        $this->addColuna("entidade")->notNull();
        $this->addColuna("id_entidade", "idEntidade");
        $this->addColuna("antes");
        $this->addColuna("depois");
        $this->addColuna("ip");
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        // Vem do JOIN com usuario; não existe na tabela.
        $this->addColuna("autor")->somenteLeitura();
    }

    /**
     * Auditoria é imutável: nunca altera uma linha.
     */
    public function altera($model) {
        Log::erro("Tentativa de alterar um registro de auditoria.");
        return false;
    }

    /**
     * Auditoria é imutável: nunca apaga uma linha.
     */
    public function delete($model) {
        Log::erro("Tentativa de apagar um registro de auditoria.");
        return false;
    }

    /**
     * Um registro com o nome do autor, ou null se não existe (confira isErro).
     */
    public function getDetalhe($id) {
        $sql = "SELECT a.*, u.nome AS autor FROM auditoria a LEFT JOIN usuario u ON u.id = a.id_usuario WHERE a.id = :id";
        return $this->getModelBySql($sql, [":id" => (int) $id]);
    }

    /**
     * Uma página dos registros, do mais novo para o mais antigo, com os filtros: acao (uma das ModelAuditoria::ACOES), autor
     * (id do usuário; 0 = Sistema), de e ate (datas "Y-m-d", ate inclusive) e a busca (nome do autor, IP, ação, entidade ou
     * id do registro). Preenche o total da Pagina com um COUNT à parte; [] se nenhum, null se deu erro.
     */
    public function getPagina($acao, $autor, $de, $ate, $pagina) {
        $pagina->setTotal(0);
        $condicoes = [];
        $parametros = [];
        if ($acao !== null) {
            $condicoes[] = "a.acao = :acao";
            $parametros[":acao"] = $acao;
        }
        if ($autor === 0) {
            $condicoes[] = "a.id_usuario IS NULL";
        }
        if ($autor !== null && $autor !== 0) {
            $condicoes[] = "a.id_usuario = :autor";
            $parametros[":autor"] = (int) $autor;
        }
        if ($de !== null) {
            $condicoes[] = "a.criado_em >= :de";
            $parametros[":de"] = $de;
        }
        if ($ate !== null) {
            $condicoes[] = "a.criado_em < DATE_ADD(:ate, INTERVAL 1 DAY)";
            $parametros[":ate"] = $ate;
        }
        if ($pagina->getBusca() !== null) {
            $condicoes[] = "(u.nome LIKE :busca1 OR a.ip LIKE :busca2 OR a.acao LIKE :busca3 OR a.entidade LIKE :busca4 OR a.id_entidade = :idEntidade)";
            $termo = $this->getTermoLike($pagina->getBusca());
            $parametros[":busca1"] = $termo;
            $parametros[":busca2"] = $termo;
            $parametros[":busca3"] = $termo;
            $parametros[":busca4"] = $termo;
            $idEntidade = null;
            if (ctype_digit($pagina->getBusca()) && strlen($pagina->getBusca()) <= 9) {
                $idEntidade = (int) $pagina->getBusca();
            }
            $parametros[":idEntidade"] = $idEntidade;
        }
        $where = "";
        if (!empty($condicoes)) {
            $where = " WHERE " . implode(" AND ", $condicoes);
        }
        $from = " FROM auditoria a LEFT JOIN usuario u ON u.id = a.id_usuario";

        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total" . $from . $where, $parametros);
        if ($linha === null) {
            return null;
        }
        $pagina->setTotal($linha["total"]);

        $sql = "SELECT a.id, a.id_usuario, a.acao, a.entidade, a.id_entidade, a.ip, a.criado_em, u.nome AS autor" . $from . $where
            . $this->getSqlOrdem($pagina, self::ORDENS, "a.criado_em DESC, a.id DESC", "a.id DESC")
            . $this->getSqlLimite();
        return $this->getModelsBySql($sql, $parametros + $this->getParametrosLimite($pagina));
    }

}
