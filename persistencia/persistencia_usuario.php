<?php

namespace Persistencia;

use Model\ModelUsuario;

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
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
    }

    /**
     * Busca o usuário pelo e-mail (login e verificação de duplicado).
     */
    public function getByEmail($email) {
        return $this->getModelByColumnValue("email", $email);
    }

    /**
     * Busca o usuário pelo id (ex.: o id guardado na Sessao).
     */
    public function getById($id) {
        return $this->getModelByColumnValue("id", $id);
    }

}
