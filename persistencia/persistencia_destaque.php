<?php

namespace Persistencia;

use Model\ModelDestaque;

/**
 * Persistência dos destaques (produtos escolhidos à mão de uma seção da home).
 * @author Walter Felipe Bachmann
 * @since 29/11/2026
 */
class PersistenciaDestaque extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelDestaque::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "destaque";
    }

    /** Liga cada coluna da tabela à propriedade do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_secao", "idSecao")->notNull()->foreignKey();
        $this->addColuna("id_produto", "idProduto")->notNull()->foreignKey();
        $this->addColuna("ordem")->notNull();
    }

    /**
     * Destaques de uma seção na ordem escolhida; null se deu erro.
     */
    public function getBySecao($idSecao) {
        return $this->getModelsBySql("SELECT * FROM destaque WHERE id_secao = :id ORDER BY ordem, id", [":id" => (int) $idSecao]);
    }

    /**
     * Destaques de todas as seções agrupados por seção (id da seção => ids dos produtos, em ordem); null se deu erro.
     */
    public function getIdsAgrupadosPorSecao() {
        $destaques = $this->getModelsBySql("SELECT * FROM destaque ORDER BY id_secao, ordem, id");
        if ($destaques === null) {
            return null;
        }
        $mapa = [];
        foreach ($destaques as $destaque) {
            $mapa[(int) $destaque->getIdSecao()][] = (int) $destaque->getIdProduto();
        }
        return $mapa;
    }

}
