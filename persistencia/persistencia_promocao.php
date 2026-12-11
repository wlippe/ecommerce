<?php

namespace Persistencia;

use Model\ModelPromocao;
use Utils\DateUtils;
use Utils\Query;

/**
 * Persistência das promoções automáticas (E53). categoria e combo (nomes das categorias) são colunas só leitura, preenchidas
 * pelas consultas com JOIN.
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class PersistenciaPromocao extends PersistenciaPadrao {

    // Ordenações da lista do painel: nome público (query "ordem") => coluna. Só estas valem.
    const ORDENS = [
        "nome" => "p.nome",
        "tipo" => "p.tipo",
        "inicio" => "p.inicio",
        "fim" => "p.fim",
        "ordem" => "p.ordem",
        "ativo" => "p.ativo",
        "atualizadoEm" => "p.atualizado_em"
    ];

    const SQL_NOMES = "SELECT p.*, c.nome AS categoria, b.nome AS combo FROM promocao p"
        . " LEFT JOIN categoria c ON c.id = p.id_categoria LEFT JOIN categoria b ON b.id = p.id_combo";

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelPromocao::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "promocao";
    }

    /** Mapeia as colunas da tabela para as propriedades do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("nome")->notNull();
        $this->addColuna("tipo")->notNull();
        $this->addColuna("id_categoria", "idCategoria")->foreignKey();
        $this->addColuna("id_combo", "idCombo")->foreignKey();
        $this->addColuna("compre");
        $this->addColuna("pague");
        $this->addColuna("percentual");
        $this->addColuna("minimo")->notNull();
        $this->addColuna("inicio");
        $this->addColuna("fim");
        $this->addColuna("ativo")->notNull();
        $this->addColuna("ordem")->notNull();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
        // Vêm do JOIN das consultas com nomes; não existem na tabela.
        $this->addColuna("categoria")->somenteLeitura();
        $this->addColuna("combo")->somenteLeitura();
    }

    /**
     * A promoção com os nomes das categorias; null se não existe (confira isErro).
     */
    public function getComNomes($id) {
        return $this->getModelBySql(self::SQL_NOMES . " WHERE p.id = :id", [":id" => (int) $id]);
    }

    /**
     * Promoções vigentes hoje (ativas e dentro da validade), por ordem e id: as que entram na conta do carrinho. null se deu erro.
     */
    public function getVigentes() {
        return $this->getModelsBySql("SELECT * FROM promocao WHERE ativo = 1 AND (inicio IS NULL OR inicio <= :hoje1)"
            . " AND (fim IS NULL OR fim >= :hoje2) ORDER BY ordem, id", [":hoje1" => DateUtils::currentDate(), ":hoje2" => DateUtils::currentDate()]);
    }

    /**
     * Uma página das promoções com os nomes das categorias, da mais recente para a mais antiga (ou na ordem da Pagina), com a
     * busca no nome. Preenche o total da Pagina com um COUNT à parte; [] se nenhuma, null se deu erro.
     */
    public function getPagina($pagina) {
        $pagina->setTotal(0);
        $where = "";
        $parametros = [];
        if ($pagina->getBusca() !== null) {
            $where = " WHERE p.nome LIKE :busca";
            $parametros = [":busca" => $this->getTermoLike($pagina->getBusca())];
        }
        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM promocao p" . $where, $parametros);
        if ($linha === null) {
            return null;
        }
        $pagina->setTotal($linha["total"]);

        $sql = self::SQL_NOMES . $where
            . $this->getSqlOrdem($pagina, self::ORDENS, "p.id DESC", "p.id DESC")
            . $this->getSqlLimite();
        return $this->getModelsBySql($sql, $parametros + $this->getParametrosLimite($pagina));
    }

}
