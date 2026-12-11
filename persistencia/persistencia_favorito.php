<?php

namespace Persistencia;

use Model\ModelFavorito;
use Utils\Query;

/**
 * Persistência dos favoritos do cliente. Todo acesso é pelo id do usuário dono; a UNIQUE (id_usuario, id_produto) segura as
 * requisições repetidas ou em paralelo.
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class PersistenciaFavorito extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelFavorito::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "favorito";
    }

    /** Liga cada coluna da tabela à propriedade do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_usuario", "idUsuario")->notNull()->foreignKey();
        $this->addColuna("id_produto", "idProduto")->notNull()->foreignKey();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        // Nome do produto: vem do JOIN da exportação; não existe na tabela.
        $this->addColuna("produto")->somenteLeitura();
    }

    /**
     * Favoritos do cliente com o nome do produto, do mais antigo ao mais novo, para a exportação (LGPD). null se deu erro.
     */
    public function getExportacao($idUsuario) {
        return $this->getModelsBySql("SELECT f.*, p.nome AS produto FROM favorito f INNER JOIN produto p ON p.id = f.id_produto"
            . " WHERE f.id_usuario = :id_usuario ORDER BY f.id", [":id_usuario" => (int) $idUsuario]);
    }

    /**
     * Favoritos do cliente, do mais novo ao mais antigo ([] se nenhum), ou null se deu erro.
     */
    public function getByUsuario($idUsuario) {
        return $this->getModelsBySql("SELECT * FROM favorito WHERE id_usuario = :id_usuario ORDER BY id DESC", [":id_usuario" => (int) $idUsuario]);
    }

    /**
     * Quantos favoritos o cliente tem, ou null se deu erro.
     */
    public function contarPorUsuario($idUsuario) {
        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM favorito WHERE id_usuario = :id_usuario", [":id_usuario" => (int) $idUsuario]);
        if ($linha === null) {
            return null;
        }
        return (int) $linha["total"];
    }

    /**
     * Favorita o produto sem erro se já era favorito (INSERT IGNORE na UNIQUE). Devolve false se deu erro.
     */
    public function adicionar($idUsuario, $idProduto) {
        $query = new Query();
        return $query->executeUpdate("INSERT IGNORE INTO favorito (id_usuario, id_produto) VALUES (:id_usuario, :id_produto)",
            [":id_usuario" => (int) $idUsuario, ":id_produto" => (int) $idProduto]) !== null;
    }

    /**
     * Tira o produto dos favoritos do cliente (sem erro se não estava). Devolve false se deu erro.
     */
    public function remover($idUsuario, $idProduto) {
        $query = new Query();
        return $query->executeUpdate("DELETE FROM favorito WHERE id_usuario = :id_usuario AND id_produto = :id_produto",
            [":id_usuario" => (int) $idUsuario, ":id_produto" => (int) $idProduto]) !== null;
    }

    /**
     * O produto já é favorito do cliente? null se deu erro.
     */
    public function isFavorito($idUsuario, $idProduto) {
        $query = new Query();
        $linha = $query->fetch("SELECT 1 AS existe FROM favorito WHERE id_usuario = :id_usuario AND id_produto = :id_produto",
            [":id_usuario" => (int) $idUsuario, ":id_produto" => (int) $idProduto]);
        if ($linha === null) {
            if ($query->isErro()) {
                return null;
            }
            return false;
        }
        return true;
    }

    /**
     * Trava a linha do cliente (FOR UPDATE) para o limite de favoritos valer com requisições ao mesmo tempo. Dentro de
     * transação; devolve false se o cliente não existe ou deu erro.
     */
    public function bloquearUsuario($idUsuario) {
        $query = new Query();
        $linha = $query->fetch("SELECT id FROM usuario WHERE id = :id FOR UPDATE", [":id" => (int) $idUsuario]);
        return $linha !== null;
    }

    /**
     * Apaga todos os favoritos do cliente (exclusão da conta). Devolve false se deu erro.
     */
    public function removerPorUsuario($idUsuario) {
        $query = new Query();
        return $query->executeSql("DELETE FROM favorito WHERE id_usuario = :id_usuario", [":id_usuario" => (int) $idUsuario]);
    }

}
