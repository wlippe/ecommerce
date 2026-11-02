<?php

namespace Controller;

use Model\ModelUsuario;
use Persistencia\PersistenciaUsuario;
use Utils\Criptografia;
use Utils\HttpStatus;
use Utils\Validate;

/**
 * API de usuários (só administrador): usuário logado e cadastro de novos usuários.
 * @author Walter Felipe Bachmann
 * @since 19/07/2023
 */
class ControllerUsuario extends ControllerPadrao {

    const TAMANHO_NOME = 100;
    const TAMANHO_EMAIL = 150;

    /**
     * GET: dados do usuário logado.
     */
    public function atual() {
        $this->responderSucesso(self::getUsuarioLogado());
    }

    /**
     * POST: nome, email, senha e tipo (0 admin, 1 cliente; padrão cliente). A senha é gravada com hash.
     */
    public function cadastrar() {
        $nome = $this->getTexto("nome");
        $email = $this->getEmail("email");
        $senha = $this->getRequest()->getParametro("senha");
        if (!is_string($senha)) {
            $senha = null;
        }
        $tipo = $this->getInteiro("tipo");
        if ($tipo === null) {
            $tipo = ModelUsuario::TIPO_CLIENTE;
        }

        $validate = new Validate();
        $validate->required("nome", $nome)->max("nome", $nome, self::TAMANHO_NOME);
        $validate->required("email", $email)->email("email", $email)->max("email", $email, self::TAMANHO_EMAIL);
        $validate->required("senha", $senha)->password("senha", $senha);
        if ($tipo !== ModelUsuario::TIPO_ADMIN && $tipo !== ModelUsuario::TIPO_CLIENTE) {
            $validate->addError("tipo", "Tipo de usuário inválido.");
        }

        $persistencia = new PersistenciaUsuario();
        if ($email !== null && $persistencia->getByEmail($email) !== null) {
            $validate->addError("email", "Já existe um usuário cadastrado com este e-mail.");
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $usuario = new ModelUsuario();
        $usuario->setNome($nome);
        $usuario->setEmail($email);
        $usuario->setSenha(Criptografia::gerarHash($senha));
        $usuario->setTipo($tipo);
        if ($persistencia->insere($usuario) === null) {
            $this->responderErro("Não foi possível cadastrar o usuário. Tente novamente.", HttpStatus::INTERNAL_SERVER_ERROR);
            return;
        }
        $this->responderCriado($usuario);
    }

}
