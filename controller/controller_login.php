<?php

namespace Controller;

use Model\ModelUsuario;
use Persistencia\PersistenciaUsuario;
use Utils\Criptografia;
use Utils\Sessao;

/**
 * Login do painel (POST nativo do formulário, com redirecionamento), logout e token CSRF.
 * A conferência do login (limites, senha, tipo, sessão e "Manter conectado") também serve à conta do cliente (ControllerCliente).
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ControllerLogin extends ControllerPadrao {

    const ROTA_PAINEL = "/admin/dashboard";
    const ROTA_LOGIN = "/admin/login";
    const ROTA_LOGIN_ERRO = "/admin/login?erro=1";
    const ROTA_LOGIN_BLOQUEADO = "/admin/login?erro=bloqueado";
    const ROTA_LOGIN_ERRO_INTERNO = "/admin/login?erro=interno";

    const LOGIN_OK = 1;
    const LOGIN_INCORRETO = 2;
    const LOGIN_BLOQUEADO = 3;
    const LOGIN_ERRO_INTERNO = 4;

    /**
     * GET: token CSRF da sessão, para o campo token_csrf dos formulários ou o cabeçalho X-Token-Csrf.
     */
    public function token() {
        $this->responderSucesso(Sessao::getTokenCsrf());
    }

    /**
     * POST do formulário de login (campos email, password e conectado); só administradores entram.
     * Erro volta para o login com ?erro=1, sem dizer o que falhou; falhas repetidas bloqueiam por 15 minutos (?erro=bloqueado).
     */
    public function autenticar() {
        $resultado = $this->entrar(ModelUsuario::TIPO_ADMIN);
        if ($resultado === self::LOGIN_OK) {
            $this->redirecionar(self::ROTA_PAINEL);
            return;
        }
        if ($resultado === self::LOGIN_BLOQUEADO) {
            $this->redirecionar(self::ROTA_LOGIN_BLOQUEADO);
            return;
        }
        if ($resultado === self::LOGIN_ERRO_INTERNO) {
            $this->redirecionar(self::ROTA_LOGIN_ERRO_INTERNO);
            return;
        }
        $this->redirecionar(self::ROTA_LOGIN_ERRO);
    }

    /**
     * POST: encerra a sessão, esquece o "Manter conectado" deste navegador e volta para o login.
     */
    public function sair() {
        self::esquecerConectado();
        Sessao::encerrar();
        $this->redirecionar(self::ROTA_LOGIN);
    }

    /**
     * Confere os campos email e password e abre a sessão se o usuário for do $tipo (admin ou cliente); devolve um LOGIN_*.
     * Usuário de outro tipo recebe o mesmo LOGIN_INCORRETO da senha errada, e a tentativa conta como falha.
     */
    protected function entrar($tipo) {
        $email = $this->getEmail("email");
        $senha = $this->getRequest()->getParametro("password");
        if (!is_string($senha) || $senha === "") {
            return self::LOGIN_INCORRETO;
        }

        // A tentativa entra no histórico como falha antes de tudo e só vira sucesso no fim (ver registrarTentativa).
        $tentativa = $this->registrarTentativa($email);
        if ($tentativa === null) {
            return self::LOGIN_ERRO_INTERNO;
        }
        if ($this->isTentativaBloqueada($tentativa)) {
            return self::LOGIN_BLOQUEADO;
        }

        $persistencia = new PersistenciaUsuario();
        $usuario = null;
        if ($email !== null) {
            $usuario = $persistencia->getByEmail($email);
        }
        if ($usuario === null && $persistencia->isErro()) {
            return self::LOGIN_ERRO_INTERNO;
        }
        if ($usuario === null) {
            Criptografia::simularVerificacao($senha);
            return self::LOGIN_INCORRETO;
        }
        if (!Criptografia::verificarSenha($senha, $usuario->getSenha()) || !$this->isTipoUsuario($usuario, $tipo)) {
            return self::LOGIN_INCORRETO;
        }

        if (Criptografia::precisaNovoHash($usuario->getSenha())) {
            $usuario->setSenha(Criptografia::gerarHash($senha));
            $persistencia->altera($usuario);
        }
        $this->confirmarTentativa($tentativa);
        Sessao::iniciarUsuario($usuario->getId(), $usuario->getAssinaturaSessao());
        if ($this->getBooleano("conectado") === true) {
            self::manterConectado($usuario);
        }
        return self::LOGIN_OK;
    }

    private function isTipoUsuario($usuario, $tipo) {
        if ($tipo === ModelUsuario::TIPO_ADMIN) {
            return $usuario->isAdmin();
        }
        return $tipo === ModelUsuario::TIPO_CLIENTE && $usuario->isCliente();
    }

}
