<?php

namespace Controller;

use Persistencia\PersistenciaUsuario;
use Utils\Criptografia;
use Utils\Sessao;

/**
 * Login do painel (POST nativo do formulário, com redirecionamento), logout e token CSRF.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ControllerLogin extends ControllerPadrao {

    const ROTA_PAINEL = "/admin/dashboard";
    const ROTA_LOGIN = "/admin/login";
    const ROTA_LOGIN_ERRO = "/admin/login?erro=1";
    const ROTA_LOGIN_BLOQUEADO = "/admin/login?erro=bloqueado";
    const ROTA_LOGIN_ERRO_INTERNO = "/admin/login?erro=interno";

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
        $email = $this->getEmail("email");
        $senha = $this->getRequest()->getParametro("password");
        if (!is_string($senha) || $senha === "") {
            $this->redirecionar(self::ROTA_LOGIN_ERRO);
            return;
        }

        // A tentativa entra no histórico como falha antes de tudo e só vira sucesso no fim (ver registrarTentativa).
        $tentativa = $this->registrarTentativa($email);
        if ($tentativa === null) {
            $this->redirecionar(self::ROTA_LOGIN_ERRO_INTERNO);
            return;
        }
        if ($this->isTentativaBloqueada($tentativa)) {
            $this->redirecionar(self::ROTA_LOGIN_BLOQUEADO);
            return;
        }

        $persistencia = new PersistenciaUsuario();
        $usuario = null;
        if ($email !== null) {
            $usuario = $persistencia->getByEmail($email);
        }
        if ($usuario === null) {
            Criptografia::simularVerificacao($senha);
            $this->redirecionar(self::ROTA_LOGIN_ERRO);
            return;
        }
        if (!Criptografia::verificarSenha($senha, $usuario->getSenha()) || !$usuario->isAdmin()) {
            $this->redirecionar(self::ROTA_LOGIN_ERRO);
            return;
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
        $this->redirecionar(self::ROTA_PAINEL);
    }

    /**
     * POST: encerra a sessão, esquece o "Manter conectado" deste navegador e volta para o login.
     */
    public function sair() {
        self::esquecerConectado();
        Sessao::encerrar();
        $this->redirecionar(self::ROTA_LOGIN);
    }

}
