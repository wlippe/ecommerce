<?php

namespace Persistencia;

use Model\ModelUsuario;
use Utils\Query;

/**
 * Persistência dos usuários.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class PersistenciaUsuario extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelUsuario::class;
    }

    public function getTable() {
        return "usuario";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("nome")->notNull();
        $this->addColuna("email")->notNull();
        $this->addColuna("senha")->notNull();
        $this->addColuna("tipo")->notNull();
        // Só o marcarVerificado grava: o altera (nome, senha) nunca desfaz a confirmação feita em outra requisição.
        $this->addColuna("verificado_em", "verificadoEm")->somenteLeitura();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
    }

    /**
     * Busca o usuário pelo e-mail (login e verificação de duplicado).
     */
    public function getByEmail($email) {
        return $this->getModelByColumnValue("email", $email);
    }

    /**
     * Usuários que têm registros na auditoria, por nome (para o filtro de autor do painel); [] se nenhum, null se deu erro.
     */
    public function getAutoresDaAuditoria() {
        $sql = "SELECT u.* FROM usuario u WHERE EXISTS (SELECT 1 FROM auditoria a WHERE a.id_usuario = u.id) ORDER BY u.nome, u.id";
        return $this->getModelsBySql($sql);
    }

    /**
     * Grava a confirmação do e-mail (agora, pelo relógio do banco); a primeira confirmação é mantida.
     */
    public function marcarVerificado($idUsuario) {
        $query = new Query();
        return $query->executeSql("UPDATE usuario SET verificado_em = COALESCE(verificado_em, NOW()) WHERE id = :id", [
            ":id" => (int) $idUsuario
        ]);
    }

}
