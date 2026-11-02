<?php

namespace Controller;

use Model\ModelTentativaLogin;
use Persistencia\PersistenciaTentativaLogin;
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
     * POST do formulário de login (campos email e password); só administradores entram.
     * Erro volta para o login com ?erro=1, sem dizer o que falhou; falhas repetidas bloqueiam por 15 minutos (?erro=bloqueado).
     */
    public function autenticar() {
        $email = $this->getEmail("email");
        $senha = $this->getRequest()->getParametro("password");
        if (!is_string($senha) || $senha === "") {
            $this->redirecionar(self::ROTA_LOGIN_ERRO);
            return;
        }

        $emailTentativa = mb_substr((string) $email, 0, ModelTentativaLogin::TAMANHO_EMAIL);
        $ip = $this->getRequest()->getIp();
        $persistenciaTentativa = new PersistenciaTentativaLogin();
        $falhasEmailIp = $persistenciaTentativa->contarRecentesPorEmailIp($emailTentativa, $ip);
        $falhasIp = $persistenciaTentativa->contarRecentesPorIp($ip);
        if (ModelTentativaLogin::isBloqueado($falhasEmailIp, $falhasIp)) {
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
            $this->registrarFalha($persistenciaTentativa, $emailTentativa, $ip);
            return;
        }
        if (!Criptografia::verificarSenha($senha, $usuario->getSenha()) || !$usuario->isAdmin()) {
            $this->registrarFalha($persistenciaTentativa, $emailTentativa, $ip);
            return;
        }

        if (Criptografia::precisaNovoHash($usuario->getSenha())) {
            $usuario->setSenha(Criptografia::gerarHash($senha));
            $persistencia->altera($usuario);
        }
        $persistenciaTentativa->removerPorEmailIp($emailTentativa, $ip);
        Sessao::iniciarUsuario($usuario->getId());
        $this->redirecionar(self::ROTA_PAINEL);
    }

    /**
     * Grava a falha, limpa as que já saíram da janela de bloqueio e volta para o login com erro.
     */
    private function registrarFalha($persistenciaTentativa, $email, $ip) {
        $tentativa = new ModelTentativaLogin();
        $tentativa->setEmail($email);
        $tentativa->setIp($ip);
        $persistenciaTentativa->insere($tentativa);
        $persistenciaTentativa->removerAntigas();
        $this->redirecionar(self::ROTA_LOGIN_ERRO);
    }

    /**
     * POST: encerra a sessão e volta para o login.
     */
    public function sair() {
        Sessao::encerrar();
        $this->redirecionar(self::ROTA_LOGIN);
    }

}
