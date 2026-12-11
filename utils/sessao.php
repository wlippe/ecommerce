<?php

namespace Utils;

/**
 * Sessão PHP com cookie seguro, expiração por inatividade, usuário logado e token CSRF.
 * Só é criada quando algo precisa ser gravado (token CSRF, login): visitante do catálogo não gera sessão.
 * Guarda o id do usuário e a assinatura da senha: o tipo (isAdmin) é conferido no banco a cada rota protegida.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class Sessao {

    const NOME_COOKIE = "LUCISESSID";
    const TEMPO_INATIVIDADE = 7200;
    const CHAVE_ID_USUARIO = "id_usuario";
    const CHAVE_ASSINATURA = "assinatura";
    const CHAVE_ULTIMO_ACESSO = "ultimo_acesso";
    const CHAVE_TOKEN_CSRF = "token_csrf";
    const CHAVE_PENDENTE_ID = "pendente_id";
    const CHAVE_PENDENTE_ASSINATURA = "pendente_assinatura";
    const CHAVE_PENDENTE_EXPIRA = "pendente_expira";
    const CHAVE_PENDENTE_ERROS = "pendente_erros";
    const CHAVE_PENDENTE_CONECTADO = "pendente_conectado";
    const CHAVE_TOTP_PROVISORIO = "totp_provisorio";
    const TEMPO_PENDENTE = 300;

    /**
     * Retoma a sessão se o navegador enviou o cookie dela; não cria sessão nova.
     * Chamado no index.php, antes de qualquer saída.
     */
    public static function retomar() {
        if (Cookie::get(self::NOME_COOKIE) !== null) {
            self::iniciar();
        }
    }

    /**
     * Inicia (ou cria) a sessão uma única vez por requisição e encerra a que passou do tempo de inatividade.
     */
    public static function iniciar() {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        if (headers_sent($arquivo, $linha)) {
            Log::erro("Sessão não iniciada: já houve saída em $arquivo:$linha");
            return;
        }

        $request = new HttpRequest();
        ini_set("session.use_strict_mode", "1");
        ini_set("session.use_only_cookies", "1");
        // Sem isso o coletor do PHP (padrão 24 min) apaga a sessão antes do tempo de inatividade.
        ini_set("session.gc_maxlifetime", (string) self::TEMPO_INATIVIDADE);
        session_name(self::NOME_COOKIE);
        session_set_cookie_params([
            "lifetime" => 0,
            "path" => "/",
            "secure" => $request->isHttps(),
            "httponly" => true,
            "samesite" => "Lax"
        ]);
        session_start();

        if (isset($_SESSION[self::CHAVE_ULTIMO_ACESSO]) && time() - $_SESSION[self::CHAVE_ULTIMO_ACESSO] > self::TEMPO_INATIVIDADE) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
        $_SESSION[self::CHAVE_ULTIMO_ACESSO] = time();
    }

    /** Lê um valor da sessão, ou null; só retoma se já houver cookie. */
    public static function get($chave) {
        self::retomar();
        if (session_status() !== PHP_SESSION_ACTIVE || !isset($_SESSION[$chave])) {
            return null;
        }
        return $_SESSION[$chave];
    }

    /** Grava um valor na sessão, criando-a se preciso. */
    public static function set($chave, $valor) {
        self::iniciar();
        $_SESSION[$chave] = $valor;
    }

    /** Apaga um valor da sessão. */
    public static function remover($chave) {
        self::retomar();
        unset($_SESSION[$chave]);
    }

    /**
     * Registra o login: troca o id da sessão (evita fixação de sessão), guarda a assinatura da senha
     * (trocar a senha derruba as outras sessões) e gera novo token CSRF.
     */
    public static function iniciarUsuario($idUsuario, $assinatura) {
        self::iniciar();
        session_regenerate_id(true);
        self::removerPendente();
        self::remover(self::CHAVE_TOTP_PROVISORIO);
        self::set(self::CHAVE_ID_USUARIO, (int) $idUsuario);
        self::set(self::CHAVE_ASSINATURA, $assinatura);
        self::set(self::CHAVE_TOKEN_CSRF, Criptografia::gerarToken());
    }

    /**
     * Após trocar a senha: troca o id da sessão e grava a assinatura nova, mantendo o usuário logado e o token CSRF.
     */
    public static function atualizarAssinatura($assinatura) {
        self::iniciar();
        session_regenerate_id(true);
        self::set(self::CHAVE_ASSINATURA, $assinatura);
    }

    /**
     * Senha conferida de quem usa as duas etapas: troca o id da sessão e guarda só o login "pendente" (usuário, assinatura,
     * prazo de 5 minutos, erros de código e "Manter conectado"), sem abrir a sessão do usuário.
     */
    public static function iniciarPendente($idUsuario, $assinatura, $conectado) {
        self::iniciar();
        session_regenerate_id(true);
        self::remover(self::CHAVE_ID_USUARIO);
        self::remover(self::CHAVE_ASSINATURA);
        self::remover(self::CHAVE_TOTP_PROVISORIO);
        self::set(self::CHAVE_PENDENTE_ID, (int) $idUsuario);
        self::set(self::CHAVE_PENDENTE_ASSINATURA, $assinatura);
        self::set(self::CHAVE_PENDENTE_EXPIRA, time() + self::TEMPO_PENDENTE);
        self::set(self::CHAVE_PENDENTE_ERROS, 0);
        self::set(self::CHAVE_PENDENTE_CONECTADO, $conectado === true);
    }

    /**
     * Id do usuário do login pendente dentro do prazo, ou null (sem pendente ou vencido).
     */
    public static function getIdPendente() {
        $id = self::get(self::CHAVE_PENDENTE_ID);
        $expira = self::get(self::CHAVE_PENDENTE_EXPIRA);
        if ($id === null || $expira === null || time() > $expira) {
            return null;
        }
        return $id;
    }

    /** Assinatura do usuário no login pendente das duas etapas. */
    public static function getAssinaturaPendente() {
        return self::get(self::CHAVE_PENDENTE_ASSINATURA);
    }

    /** Indica se o login pendente pediu "Manter conectado". */
    public static function isConectadoPendente() {
        return self::get(self::CHAVE_PENDENTE_CONECTADO) === true;
    }

    /**
     * Conta mais um código errado no login pendente e devolve o total.
     */
    public static function registrarErroPendente() {
        $erros = (int) self::get(self::CHAVE_PENDENTE_ERROS) + 1;
        self::set(self::CHAVE_PENDENTE_ERROS, $erros);
        return $erros;
    }

    /** Descarta todos os dados do login pendente. */
    public static function removerPendente() {
        self::remover(self::CHAVE_PENDENTE_ID);
        self::remover(self::CHAVE_PENDENTE_ASSINATURA);
        self::remover(self::CHAVE_PENDENTE_EXPIRA);
        self::remover(self::CHAVE_PENDENTE_ERROS);
        self::remover(self::CHAVE_PENDENTE_CONECTADO);
    }

    /**
     * Retorna o id do usuário logado, ou null.
     */
    public static function getIdUsuario() {
        return self::get(self::CHAVE_ID_USUARIO);
    }

    /** Assinatura (senha e e-mail) do usuário da sessão. */
    public static function getAssinatura() {
        return self::get(self::CHAVE_ASSINATURA);
    }

    /** Indica se há usuário logado na sessão. */
    public static function isLogado() {
        return self::getIdUsuario() !== null;
    }

    /**
     * Faz o logout: limpa os dados, apaga o cookie e destrói a sessão.
     */
    public static function encerrar() {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        $_SESSION = [];
        Cookie::remover(session_name());
        session_destroy();
    }

    /**
     * Retorna o token CSRF da sessão, criando-o (e a sessão) se ainda não existir.
     * Vai num campo oculto dos formulários ou no cabeçalho X-Token-Csrf das chamadas $http.
     */
    public static function getTokenCsrf() {
        $token = self::get(self::CHAVE_TOKEN_CSRF);
        if ($token === null) {
            $token = Criptografia::gerarToken();
            self::set(self::CHAVE_TOKEN_CSRF, $token);
        }
        return $token;
    }

    /**
     * Confere o token enviado com o da sessão; obrigatório em toda rota que escreve no banco.
     */
    public static function validarTokenCsrf($token) {
        return Criptografia::compararToken(self::get(self::CHAVE_TOKEN_CSRF), $token);
    }

}
