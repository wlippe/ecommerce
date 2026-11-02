<?php

namespace App\Controller;

use App\Persistencia\PersistenciaUsuario;
use App\Model\ModelUsuario;
use Utils\Criptografia;
use Utils\Validate;
use Utils\Sessao;

/**
 * Controlador de usuários.
 * @author Walter Felipe Bachmann
 * @since 19/07/2023
 */
class ControllerUsuario extends ControllerPadrao {

    public function cadastrar() {
        $nome = $this->getParametro("nome");
        $email = $this->getParametro("email");
        $senha = $this->getParametro("senha");

        $oValidate = new Validate();

        $oPersistenciaUsuario = new PersistenciaUsuario();

        $existeUsuario = $oPersistenciaUsuario->getUsuarioFromEmail($email);

        // Se já existe um usuário cadastrado, não precisa fazer as outras validações. 
        if ($existeUsuario) {
            $oValidate->addError("unique", "Já existe um usuário cadastrado para este email.");
        } else {
            $oValidate->required("nome", $nome)->password("senha", $senha)->email("email", $email);
        }

        if ($oValidate->checkErrors()) {
            $oModelUsuario = new ModelUsuario();
            $oModelUsuario->setNome($nome);
            $oModelUsuario->setEmail($email);
            $oModelUsuario->setSenha(Criptografia::encript($senha));
            $oModelUsuario->setTipo(ModelUsuario::TIPO_CLIENTE);
    
            $oPersistenciaUsuario = new PersistenciaUsuario();
            $oPersistenciaUsuario->insere($oModelUsuario);

            $oUsuario = $oPersistenciaUsuario->getUsuarioFromEmail($email);
        
            Sessao::iniciaSessaoUsuario($oUsuario);

            toJson(['success' => "Usuário cadastrado com sucesso!"]);
        }
    }

    public function listar() {
        $oPersistenciaUsuario = new PersistenciaUsuario();
        $aUsuarios = $oPersistenciaUsuario->getAll();
        $results = getArrayStdObject($aUsuarios);
        toJson($results);
    }

}
