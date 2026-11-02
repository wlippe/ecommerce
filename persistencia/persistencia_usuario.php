<?php

namespace Persistencia;

use Persistencia\PersistenciaPadrao;
use Model\ModelUsuario;
use Utils\Query;

/**
 * Persistencia de dados do usuário.
 * @author Walter Felipe Bachmann
 */
class PersistenciaUsuario extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelUsuario::class;
    }

    public function getTable() {
        return "tbusuario";
    }

    public function setRelacionamento() {   
        $this->addColuna("usucodigo", "codigo")->primaryKey()->autoIncrement();
        $this->addColuna("usunome", "nome");
        $this->addColuna("usuemail", "email");
        $this->addColuna("ususenha", "senha");
        $this->addColuna("usutipo", "tipo");
    }

    public function getUsuarioFromEmail($email) {
        return parent::getModelByColumnValue("usuemail", $email);
    }

    public function getAll() {
        $usuarios = [];
        $query = new Query();
        $results = $query->fetchAll("select * from tbusuario");
        if ($results) {
            foreach ($results as $result) {
                $usuario = new ModelUsuario();
                $usuario->setCodigo($result["usucodigo"]);
                $usuario->setNome($result["usunome"]);
                $usuario->setEmail($result["usuemail"]);
                $usuario->setTipo($result["usutipo"]);
                $usuarios[] = $usuario;
            }
        }
        return $usuarios;
    }

}
