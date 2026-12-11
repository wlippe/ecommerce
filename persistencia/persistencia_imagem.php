<?php

namespace Persistencia;

use Model\ModelImagem;

/**
 * Persistência das imagens dos produtos.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class PersistenciaImagem extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelImagem::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "imagem";
    }

    /** Liga cada coluna da tabela à propriedade do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_produto", "idProduto")->notNull()->foreignKey();
        $this->addColuna("arquivo")->notNull();
        $this->addColuna("ordem")->notNull();
    }

    /**
     * Retorna as imagens do produto com a capa primeiro.
     */
    public function getByProduto($idProduto) {
        $sql = "SELECT * FROM imagem WHERE id_produto = :id_produto ORDER BY ordem, id";
        return $this->getModelsBySql($sql, [":id_produto" => (int) $idProduto]);
    }

    /**
     * Imagens dos produtos informados agrupadas por produto (id do produto => lista), com a capa primeiro; null se deu erro.
     */
    public function getAgrupadasPorProduto($idsProduto) {
        $mapa = [];
        if (empty($idsProduto)) {
            return $mapa;
        }

        $parametros = $this->getParametrosIds($idsProduto);
        $sql = "SELECT * FROM imagem WHERE id_produto IN (" . implode(", ", array_keys($parametros)) . ")"
            . " ORDER BY id_produto, ordem, id";
        $imagens = $this->getModelsBySql($sql, $parametros);
        if ($imagens === null) {
            return null;
        }
        foreach ($imagens as $imagem) {
            $mapa[(int) $imagem->getIdProduto()][] = $imagem;
        }
        return $mapa;
    }

}
