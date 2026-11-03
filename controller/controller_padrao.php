<?php

namespace Controller;

use Model\ModelToken;
use Persistencia\PersistenciaToken;
use Persistencia\PersistenciaUsuario;
use Utils\Cookie;
use Utils\Criptografia;
use Utils\HttpRequest;
use Utils\HttpResponse;
use Utils\HttpStatus;
use Utils\Sanitizacao;
use Utils\Sessao;

/**
 * Base dos controllers da API: leitura sanitizada dos parâmetros e respostas JSON padrão.
 * Login e CSRF já são conferidos pelo ControllerRoute antes de chegar aqui.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
abstract class ControllerPadrao {

    const MENSAGEM_ERRO_VALIDACAO = "Verifique os dados informados.";
    const MENSAGEM_NAO_ENCONTRADO = "Registro não encontrado.";
    const COOKIE_CONECTADO = "LUCICONECTADO";

    private static $usuarioLogado = null;
    private static $usuarioCarregado = false;

    private $request;
    private $response;

    public function __construct() {
        $this->request = new HttpRequest();
        $this->response = new HttpResponse();
    }

    protected function getRequest() {
        return $this->request;
    }

    protected function getResponse() {
        return $this->response;
    }

    /**
     * Parâmetro do corpo (JSON ou formulário) como texto limpo, ou null.
     */
    protected function getTexto($nome) {
        return Sanitizacao::texto($this->request->getParametro($nome));
    }

    protected function getInteiro($nome) {
        return Sanitizacao::inteiro($this->request->getParametro($nome));
    }

    protected function getDecimal($nome) {
        return Sanitizacao::decimal($this->request->getParametro($nome));
    }

    protected function getEmail($nome) {
        return Sanitizacao::email($this->request->getParametro($nome));
    }

    protected function getBooleano($nome) {
        return Sanitizacao::booleano($this->request->getParametro($nome));
    }

    /**
     * Parâmetro do corpo com vários valores (campo[] do formulário) como lista de textos limpos.
     */
    protected function getListaTexto($nome) {
        return Sanitizacao::listaTexto($this->request->getParametro($nome));
    }

    /**
     * Parâmetro da query string (?nome=valor) como texto limpo, ou null.
     */
    protected function getQueryTexto($nome) {
        return Sanitizacao::texto($this->request->getQuery($nome));
    }

    protected function getQueryInteiro($nome) {
        return Sanitizacao::inteiro($this->request->getQuery($nome));
    }

    protected function responderSucesso($dados, $status = HttpStatus::OK, $meta = null) {
        $this->response->sucesso($dados, $status, $meta);
    }

    protected function responderCriado($dados) {
        $this->response->sucesso($dados, HttpStatus::CREATED);
    }

    protected function responderSemConteudo() {
        $this->response->semConteudo();
    }

    protected function responderErro($mensagem, $status = HttpStatus::BAD_REQUEST, $detalhes = null) {
        $this->response->erro($mensagem, $status, $detalhes);
    }

    /**
     * Responde 500 com a mensagem genérica; o detalhe técnico já foi para o Log.
     */
    protected function responderErroInterno() {
        $this->response->erro(HttpResponse::MENSAGEM_ERRO_INTERNO, HttpStatus::INTERNAL_SERVER_ERROR);
    }

    /**
     * Responde 422 com o mapa campo => mensagem do Validate.
     */
    protected function responderErroValidacao($validate) {
        $this->response->erro(self::MENSAGEM_ERRO_VALIDACAO, HttpStatus::UNPROCESSABLE_ENTITY, $validate->getErrors());
    }

    protected function responderNaoEncontrado($mensagem = self::MENSAGEM_NAO_ENCONTRADO) {
        $this->response->erro($mensagem, HttpStatus::NOT_FOUND);
    }

    /**
     * Redireciona (302) para um caminho interno da aplicação; endereços externos são recusados.
     */
    protected function redirecionar($caminho) {
        if (!str_starts_with($caminho, "/") || str_starts_with($caminho, "//")) {
            $caminho = "/";
        }
        header("Location: " . $caminho, true, 302);
    }

    /**
     * Id do usuário logado, já conferido pelo ControllerRoute nas rotas ->admin().
     */
    protected function getIdUsuarioLogado() {
        return Sessao::getIdUsuario();
    }

    /**
     * Usuário logado carregado do banco (uma vez por requisição), ou null. Sem sessão, tenta o "Manter conectado".
     * O tipo (isAdmin) vem sempre do banco, nunca só da sessão. Usado também pelo ControllerRoute.
     */
    public static function getUsuarioLogado() {
        if (!self::$usuarioCarregado) {
            self::$usuarioCarregado = true;
            self::$usuarioLogado = self::carregarUsuarioDaSessao();
            if (self::$usuarioLogado === null) {
                self::$usuarioLogado = self::restaurarUsuarioConectado();
            }
        }
        return self::$usuarioLogado;
    }

    /**
     * Cria o token "Manter conectado" e grava o cookie com ele, válido por 30 dias.
     */
    protected static function manterConectado($usuario) {
        $persistencia = new PersistenciaToken();
        $persistencia->removerExpirados();
        $token = $persistencia->criar($usuario->getId(), ModelToken::TIPO_CONECTADO, ModelToken::MINUTOS_CONECTADO);
        if ($token !== null) {
            Cookie::set(self::COOKIE_CONECTADO, $token, ModelToken::MINUTOS_CONECTADO * 60);
        }
    }

    /**
     * Logout: apaga o token "Manter conectado" deste navegador e o cookie.
     */
    protected static function esquecerConectado() {
        $tokenPublico = Cookie::get(self::COOKIE_CONECTADO);
        if ($tokenPublico === null) {
            return;
        }
        $persistencia = new PersistenciaToken();
        $token = $persistencia->getValido($tokenPublico, ModelToken::TIPO_CONECTADO);
        if ($token !== null) {
            $persistencia->delete($token);
        }
        Cookie::remover(self::COOKIE_CONECTADO);
    }

    /**
     * Usuário da sessão, desde que a senha não tenha mudado depois do login (assinatura); senão encerra a sessão.
     */
    private static function carregarUsuarioDaSessao() {
        $id = Sessao::getIdUsuario();
        if ($id === null) {
            return null;
        }
        $persistencia = new PersistenciaUsuario();
        $usuario = $persistencia->getById($id);
        if ($usuario === null || !Criptografia::compararToken($usuario->getAssinaturaSessao(), Sessao::getAssinatura())) {
            Sessao::encerrar();
            return null;
        }
        return $usuario;
    }

    /**
     * Sem sessão, mas com o cookie "Manter conectado" válido de um administrador: abre a sessão de novo.
     */
    private static function restaurarUsuarioConectado() {
        $tokenPublico = Cookie::get(self::COOKIE_CONECTADO);
        if ($tokenPublico === null) {
            return null;
        }

        $persistenciaToken = new PersistenciaToken();
        $token = $persistenciaToken->getValido($tokenPublico, ModelToken::TIPO_CONECTADO);
        $usuario = null;
        if ($token !== null) {
            $persistencia = new PersistenciaUsuario();
            $usuario = $persistencia->getById($token->getIdUsuario());
        }
        if ($usuario === null || !$usuario->isAdmin()) {
            Cookie::remover(self::COOKIE_CONECTADO);
            return null;
        }

        Sessao::iniciarUsuario($usuario->getId(), $usuario->getAssinaturaSessao());
        return $usuario;
    }

}
