<?php

namespace Controller;

use Model\ModelLogin;
use Persistencia\PersistenciaLogin;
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

    // Hash sem senha conhecida: usado quando o e-mail não existe, para o tempo de resposta não revelar isso.
    const HASH_FICTICIO = "\$2y\$10\$4Rvq/2en4LYjiOKxM1kwqOO2IiXe6zsc76pVjkFUrQV1XnwLs7XAq";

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

        $emailLogin = mb_substr((string) $email, 0, ModelLogin::TAMANHO_EMAIL);
        $ip = $this->getRequest()->getIp();
        $persistenciaLogin = new PersistenciaLogin();
        $falhasEmailIp = $persistenciaLogin->contarFalhasRecentesPorEmailIp($emailLogin, $ip);
        $falhasIp = $persistenciaLogin->contarFalhasRecentesPorIp($ip);
        if (ModelLogin::isBloqueado($falhasEmailIp, $falhasIp)) {
            $this->redirecionar(self::ROTA_LOGIN_BLOQUEADO);
            return;
        }

        $persistencia = new PersistenciaUsuario();
        $usuario = null;
        if ($email !== null) {
            $usuario = $persistencia->getByEmail($email);
        }
        if ($usuario === null) {
            Criptografia::verificarSenha($senha, self::HASH_FICTICIO);
            $this->registrarLogin($persistenciaLogin, $emailLogin, $ip, false);
            $this->redirecionar(self::ROTA_LOGIN_ERRO);
            return;
        }
        if (!Criptografia::verificarSenha($senha, $usuario->getSenha()) || !$usuario->isAdmin()) {
            $this->registrarLogin($persistenciaLogin, $emailLogin, $ip, false);
            $this->redirecionar(self::ROTA_LOGIN_ERRO);
            return;
        }

        if (Criptografia::precisaNovoHash($usuario->getSenha())) {
            $usuario->setSenha(Criptografia::gerarHash($senha));
            $persistencia->altera($usuario);
        }
        $this->registrarLogin($persistenciaLogin, $emailLogin, $ip, true);
        Sessao::iniciarUsuario($usuario->getId(), $usuario->getAssinaturaSessao());
        if ($this->getBooleano("conectado") === true) {
            self::manterConectado($usuario);
        }
        $this->redirecionar(self::ROTA_PAINEL);
    }

    /**
     * Grava o login no histórico (e-mail, IP e se deu certo); dia e hora vêm do banco.
     */
    private function registrarLogin($persistenciaLogin, $email, $ip, $sucesso) {
        $login = new ModelLogin();
        $login->setEmail($email);
        $login->setIp($ip);
        $login->setSucesso($sucesso);
        $persistenciaLogin->insere($login);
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
