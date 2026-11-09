<?php

namespace Controller;

use Model\ModelUsuario;
use Persistencia\PersistenciaUsuario;
use Utils\Criptografia;
use Utils\Log;
use Utils\Sessao;
use Utils\Totp;

/**
 * Login do painel (POST nativo do formulário, com redirecionamento), segunda etapa (código do aplicativo ou de recuperação),
 * logout e token CSRF. A conferência do login (limites, senha, tipo, sessão e "Manter conectado") também serve à conta do
 * cliente (ControllerCliente); as duas etapas valem só para o administrador.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ControllerLogin extends ControllerPadrao {

    const ROTA_PAINEL = "/admin/dashboard";
    const ROTA_LOGIN = "/admin/login";
    const ROTA_LOGIN_ERRO = "/admin/login?erro=1";
    const ROTA_LOGIN_BLOQUEADO = "/admin/login?erro=bloqueado";
    const ROTA_LOGIN_ERRO_INTERNO = "/admin/login?erro=interno";
    const ROTA_LOGIN_EXPIRADO = "/admin/login?erro=expirado";
    const ROTA_LOGIN_TENTATIVAS = "/admin/login?erro=tentativas";
    const ROTA_CODIGO = "/admin/login/codigo";
    const ROTA_CODIGO_ERRO = "/admin/login/codigo?erro=1";
    const ROTA_CODIGO_BLOQUEADO = "/admin/login/codigo?erro=bloqueado";
    const ROTA_CODIGO_ERRO_INTERNO = "/admin/login/codigo?erro=interno";

    const LOGIN_OK = 1;
    const LOGIN_INCORRETO = 2;
    const LOGIN_BLOQUEADO = 3;
    const LOGIN_ERRO_INTERNO = 4;
    const LOGIN_CODIGO = 5;

    // Códigos errados que descartam o login pendente (a tabela login também conta cada um, com os limites de sempre).
    const LIMITE_ERROS_CODIGO = 5;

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
        if ($resultado === self::LOGIN_CODIGO) {
            $this->redirecionar(self::ROTA_CODIGO);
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
     * POST da segunda etapa (campo codigo: 6 dígitos do aplicativo ou um código de recuperação), com o login pendente da senha.
     * Certo: abre a sessão e só então grava o "Manter conectado" pedido. Errado conta na tabela login; 5 erros ou o prazo
     * de 5 minutos vencido descartam o pendente e voltam ao login.
     */
    public function conferirCodigo() {
        $idPendente = Sessao::getIdPendente();
        if ($idPendente === null) {
            Sessao::removerPendente();
            $this->redirecionar(self::ROTA_LOGIN_EXPIRADO);
            return;
        }

        $persistencia = new PersistenciaUsuario();
        $usuario = $persistencia->getById($idPendente);
        if ($usuario === null && $persistencia->isErro()) {
            $this->redirecionar(self::ROTA_CODIGO_ERRO_INTERNO);
            return;
        }
        // Senha trocada ou duas etapas desativadas/reativadas depois da senha: o pendente não vale mais.
        if ($usuario === null || !$usuario->isAdmin() || !$usuario->isTotpAtivo()
            || !Criptografia::compararToken($usuario->getAssinaturaSessao(), Sessao::getAssinaturaPendente())) {
            Sessao::removerPendente();
            $this->redirecionar(self::ROTA_LOGIN_EXPIRADO);
            return;
        }

        $tentativa = $this->registrarTentativa($usuario->getEmail());
        if ($tentativa === null) {
            $this->redirecionar(self::ROTA_CODIGO_ERRO_INTERNO);
            return;
        }
        if ($this->isTentativaBloqueada($tentativa)) {
            $this->redirecionar(self::ROTA_CODIGO_BLOQUEADO);
            return;
        }

        $confere = $this->conferirSegundoFator($usuario, $this->getTexto("codigo"), true);
        if ($confere === null) {
            $this->redirecionar(self::ROTA_CODIGO_ERRO_INTERNO);
            return;
        }
        if ($confere === false) {
            if (Sessao::registrarErroPendente() >= self::LIMITE_ERROS_CODIGO) {
                Sessao::removerPendente();
                self::esquecerConectado();
                $this->redirecionar(self::ROTA_LOGIN_TENTATIVAS);
                return;
            }
            $this->redirecionar(self::ROTA_CODIGO_ERRO);
            return;
        }

        $conectado = Sessao::isConectadoPendente();
        $this->confirmarTentativa($tentativa);
        Sessao::iniciarUsuario($usuario->getId(), $usuario->getAssinaturaSessao());
        if ($conectado) {
            // Troca o token deste navegador (se veio do cookie) por um novo, criado só depois do código.
            self::esquecerConectado();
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

    /**
     * Confere os campos email e password e abre a sessão se o usuário for do $tipo (admin ou cliente); devolve um LOGIN_*.
     * Usuário de outro tipo recebe o mesmo LOGIN_INCORRETO da senha errada, e a tentativa conta como falha.
     * Administrador com duas etapas não entra aqui: fica um login pendente e o retorno é LOGIN_CODIGO.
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
        if ($usuario->isAdmin() && $usuario->isTotpAtivo()) {
            if (!Totp::isChaveConfigurada()) {
                Log::erro("Login com duas etapas indisponível: CHAVE_TOTP ausente ou inválida no config.php (ou extensão sodium inativa).");
                return self::LOGIN_ERRO_INTERNO;
            }
            // A senha não abre a sessão nem confirma a tentativa: isso fica para o código (conferirCodigo).
            Sessao::iniciarPendente($usuario->getId(), $usuario->getAssinaturaSessao(), $this->getBooleano("conectado") === true);
            return self::LOGIN_CODIGO;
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
