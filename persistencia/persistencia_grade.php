<?php

namespace Persistencia;

use Model\ModelGrade;

/**
 * Persistência da grade de tamanhos dos produtos.
 * @author Walter Felipe Bachmann
 * @since 03/11/2026
 */
class PersistenciaGrade extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelGrade::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "grade";
    }

    /** Liga cada coluna da tabela à propriedade do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_produto", "idProduto")->notNull()->foreignKey();
        $this->addColuna("id_tamanho", "idTamanho")->notNull()->foreignKey();
    }

    /**
     * Grade dos produtos informados agrupada por produto (id do produto => lista), na ordem dos tamanhos; null se deu erro.
     */
    public function getAgrupadasPorProduto($idsProduto) {
        $mapa = [];
        if (empty($idsProduto)) {
            return $mapa;
        }
        $parametros = $this->getParametrosIds($idsProduto);
        $sql = "SELECT g.* FROM grade g INNER JOIN tamanho t ON t.id = g.id_tamanho"
            . " WHERE g.id_produto IN (" . implode(", ", array_keys($parametros)) . ")"
            . " ORDER BY g.id_produto, t.ordem, t.nome";
        $grades = $this->getModelsBySql($sql, $parametros);
        if ($grades === null) {
            return null;
        }
        foreach ($grades as $grade) {
            $mapa[(int) $grade->getIdProduto()][] = $grade;
        }
        return $mapa;
    }

    /**
     * Indica se o tamanho faz parte da grade do produto. Com $bloquear, impede que a linha saia da grade até o fim da
     * transação (LOCK IN SHARE MODE); se outra transação estiver tirando, espera ela terminar.
     */
    public function isNaGrade($idProduto, $idTamanho, $bloquear = false) {
        $sql = "SELECT * FROM grade WHERE id_produto = :id_produto AND id_tamanho = :id_tamanho ORDER BY id LIMIT 1";
        if ($bloquear) {
            $sql .= " LOCK IN SHARE MODE";
        }
        $grade = $this->getModelBySql($sql, [":id_produto" => (int) $idProduto, ":id_tamanho" => (int) $idTamanho]);
        return $grade !== null;
    }

    /**
     * Retorna a grade do produto, ou null se deu erro no banco.
     */
    public function getByProduto($idProduto) {
        $sql = "SELECT * FROM grade WHERE id_produto = :id_produto ORDER BY id";
        return $this->getModelsBySql($sql, [":id_produto" => (int) $idProduto]);
    }

}
