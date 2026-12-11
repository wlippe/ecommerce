<?php

namespace Controller;

use Model\ModelFuncionalidade;
use Persistencia\PersistenciaFuncionalidade;
use Utils\HttpRequest;
use Utils\HttpResponse;
use Utils\HttpStatus;
use Utils\Log;
use Utils\Route;
use Utils\Sessao;
use Utils\TratamentoErro;

use const DIR_ROOT;

/**
 * Roteador da aplicação: registra as rotas, aplica as proteções (login e CSRF) e despacha a requisição.
 * @author Walter Felipe Bachmann
 * @since 27/10/2026
 */
class ControllerRoute {

    const ROTA_LOGIN = "/admin/login";
    const ROTA_LOGIN_SESSAO_EXPIRADA = "/admin/login?erro=sessao";
    const ROTA_LOGIN_CODIGO = "/admin/login/codigo";
    const ROTA_PAINEL = "/admin/dashboard";
    const PREFIXO_CONTA = "/conta";
    const ROTA_CONTA_ENTRAR = "/conta/entrar";
    const ROTA_CONTA_SESSAO_EXPIRADA = "/conta/entrar?erro=sessao";
    const HEADER_TOKEN_CSRF = "X-Token-Csrf";
    const HEADER_TOKEN_CSRF_INVALIDO = "X-Token-Csrf-Invalido";
    const CAMPO_TOKEN_CSRF = "token_csrf";
    const MENSAGEM_TOKEN_CSRF_INVALIDO = "Sessão expirada. Recarregue a página e tente novamente.";

    private $routes = [];
    private $fallback = null;
    private $request;

    /** Cria o roteador com a requisição atual. */
    public function __construct() {
        $this->request = new HttpRequest();
    }

    /**
     * Registra uma rota GET da API, que chama $controller->$method(); $controller é o nome completo da classe em texto ("Controller\ControllerCor").
     */
    public function get($caminho, $controller, $method) {
        $route = $this->criarRoute(Route::TYPE_GET, $caminho);
        $route->setController($controller);
        $route->setMethod($method);
        return $route;
    }

    /**
     * Registra uma rota POST da API, que chama $controller->$method(); exige token CSRF. $controller é o nome completo da classe em texto.
     */
    public function post($caminho, $controller, $method) {
        $route = $this->criarRoute(Route::TYPE_POST, $caminho);
        $route->setController($controller);
        $route->setMethod($method);
        return $route;
    }

    /**
     * Registra uma tela: o arquivo (relativo à raiz do projeto) é incluído na resposta.
     */
    public function view($caminho, $view) {
        $route = $this->criarRoute(Route::TYPE_VIEW, $caminho);
        $route->setView($view);
        return $route;
    }

    /**
     * Registra uma tela de prefixo: atende todo caminho debaixo do prefixo ("/produto/"); uma rota de caminho exato tem prioridade.
     * A view lê o caminho pedido, confere o resto e responde 404 ou redirecionamento por conta própria.
     */
    public function viewPrefixo($prefixo, $view) {
        $route = new Route();
        $route->setType(Route::TYPE_VIEW);
        $route->setRoute("/" . trim($prefixo, "/") . "/");
        $route->setView($view);
        $route->prefixo();
        $this->routes[] = $route;
        return $route;
    }

    /**
     * Define a tela de página não encontrada (404).
     */
    public function fallback($view) {
        $route = new Route();
        $route->setType(Route::TYPE_VIEW);
        $route->setView($view);
        $this->fallback = $route;
        return $route;
    }

    /**
     * Encontra a rota do caminho/método pedido, aplica as proteções e a executa.
     */
    public function process() {
        $caminho = $this->request->getCaminho();
        $metodo = $this->request->getMetodo();

        $route = $this->getRoute($caminho, $metodo);
        if ($route === null) {
            // Nas telas, método errado (ex.: GET em rota só POST) mostra a página não encontrada.
            if ($this->existeCaminho($caminho) && $this->request->isEsperaJson()) {
                $this->responderErro("Método não permitido.", HttpStatus::METHOD_NOT_ALLOWED);
                return;
            }
            $this->processNaoEncontrado();
            return;
        }

        // Funcionalidade desligada (F03): 404 antes do login, da permissão e do CSRF, para não revelar que a rota existe.
        if ($route->getFuncionalidade() !== null) {
            if (!ModelFuncionalidade::isChaveValida($route->getFuncionalidade())) {
                Log::erro("Rota " . $route->getRoute() . ": funcionalidade " . $route->getFuncionalidade() . " desconhecida.");
                $this->responderErro(HttpResponse::MENSAGEM_ERRO_INTERNO, HttpStatus::INTERNAL_SERVER_ERROR);
                return;
            }
            $persistencia = new PersistenciaFuncionalidade();
            if (!$persistencia->isAtiva($route->getFuncionalidade())) {
                $this->processNaoEncontrado();
                return;
            }
        }

        if ($route->isAdmin() || $route->isCliente()) {
            $usuario = ControllerPadrao::getUsuarioLogado();
            if ($usuario === null && ControllerPadrao::isErroUsuarioLogado()) {
                $this->responderErro(HttpResponse::MENSAGEM_ERRO_INTERNO, HttpStatus::INTERNAL_SERVER_ERROR);
                return;
            }
            if ($usuario === null) {
                $this->processNaoAutorizado($route);
                return;
            }
            if (($route->isAdmin() && !$usuario->isAdmin()) || ($route->isCliente() && !$usuario->isCliente())) {
                $this->processAcessoNegado($route);
                return;
            }
            if ($route->getPermissao() !== null && !$usuario->temPermissao($route->getPermissao())) {
                $this->processPermissaoNegada($route);
                return;
            }
        }

        if ($route->getType() === Route::TYPE_POST && $this->request->isCorpoExcedido()) {
            $this->responderErro("Os dados enviados passam do tamanho máximo permitido.", HttpStatus::PAYLOAD_TOO_LARGE);
            return;
        }

        // Webhook (->semCsrf()): sem sessão nem token; a assinatura do provedor é conferida no próprio controller.
        if ($route->getType() === Route::TYPE_POST && !$route->isSemCsrf() && !$this->isTokenCsrfValido()) {
            $this->processTokenCsrfInvalido();
            return;
        }

        if ($route->getType() === Route::TYPE_VIEW) {
            $this->processView($route);
            return;
        }
        if ($this->request->isJson() && trim($this->request->getCorpo()) !== "" && $this->request->getJson() === null) {
            $this->responderErro("O corpo da requisição não é um JSON válido em UTF-8.", HttpStatus::BAD_REQUEST);
            return;
        }
        $this->processController($route);
    }

    /**
     * Cria a rota com o caminho normalizado ("/admin/" vira "/admin") e adiciona na lista.
     */
    private function criarRoute($tipo, $caminho) {
        $route = new Route();
        $route->setType($tipo);
        $route->setRoute("/" . trim($caminho, "/"));
        $this->routes[] = $route;
        return $route;
    }

    /**
     * Retorna a rota com o caminho e o método pedidos (o caminho exato antes do prefixo), ou null.
     */
    private function getRoute($caminho, $metodo) {
        foreach ($this->routes as $route) {
            if ($route->getRoute() === $caminho && $route->isMetodoAceito($metodo)) {
                return $route;
            }
        }
        foreach ($this->routes as $route) {
            if ($route->isCaminhoDoPrefixo($caminho) && $route->isMetodoAceito($metodo)) {
                return $route;
            }
        }
        return null;
    }

    /**
     * Indica se o caminho existe para algum método (para responder 405 em vez de 404); rota de funcionalidade desligada não conta.
     */
    private function existeCaminho($caminho) {
        foreach ($this->routes as $route) {
            if ($route->getRoute() === $caminho && $this->isFuncionalidadeLigada($route)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Diz se a rota não depende de funcionalidade ou se a dela está ligada (chave desconhecida conta como ligada aqui; o process
     * responde 500 quando a rota é chamada).
     */
    private function isFuncionalidadeLigada($route) {
        if ($route->getFuncionalidade() === null || !ModelFuncionalidade::isChaveValida($route->getFuncionalidade())) {
            return true;
        }
        $persistencia = new PersistenciaFuncionalidade();
        return $persistencia->isAtiva($route->getFuncionalidade());
    }

    /**
     * Confere o token CSRF enviado no cabeçalho X-Token-Csrf ou no campo token_csrf do formulário/JSON.
     */
    private function isTokenCsrfValido() {
        $token = $this->request->getHeader(self::HEADER_TOKEN_CSRF);
        if ($token === null) {
            $token = $this->request->getParametro(self::CAMPO_TOKEN_CSRF);
        }
        return Sessao::validarTokenCsrf($token);
    }

    /**
     * Token CSRF ausente ou inválido. Formulário nativo volta para o login da área (painel ou conta da loja) com aviso de
     * sessão expirada; chamada que espera JSON recebe 403 com o cabeçalho X-Token-Csrf-Invalido, para o front renovar o token.
     */
    private function processTokenCsrfInvalido() {
        if (!$this->request->isEsperaJson()) {
            if ($this->isAreaConta()) {
                header("Location: " . self::ROTA_CONTA_SESSAO_EXPIRADA, true, 302);
                return;
            }
            header("Location: " . self::ROTA_LOGIN_SESSAO_EXPIRADA, true, 302);
            return;
        }
        $response = new HttpResponse();
        $response->setHeader(self::HEADER_TOKEN_CSRF_INVALIDO, "1");
        $response->erro(self::MENSAGEM_TOKEN_CSRF_INVALIDO, HttpStatus::FORBIDDEN);
    }

    /**
     * Instancia o controller da rota (nome completo da classe em texto) e chama o método; rota mal configurada vai para
     * o Log. O nome vem só do web.php, nunca da requisição.
     */
    private function processController($route) {
        $classe = $route->getController();
        $metodo = $route->getMethod();
        if (!class_exists($classe) || !is_subclass_of($classe, ControllerPadrao::class)) {
            Log::erro("Rota " . $route->getRoute() . ": controller $classe inexistente ou não estende ControllerPadrao.");
            $this->responderErro(HttpResponse::MENSAGEM_ERRO_INTERNO, HttpStatus::INTERNAL_SERVER_ERROR);
            return;
        }

        $controller = new $classe();
        if (!is_callable([$controller, $metodo])) {
            Log::erro("Rota " . $route->getRoute() . ": método $classe::$metodo inexistente ou não público.");
            $this->responderErro(HttpResponse::MENSAGEM_ERRO_INTERNO, HttpStatus::INTERNAL_SERVER_ERROR);
            return;
        }
        $controller->$metodo();
    }

    /**
     * Inclui o arquivo da tela; arquivo inexistente vai para o Log e responde 500.
     */
    private function processView($route) {
        $arquivo = DIR_ROOT . "/" . $route->getView();
        if (!is_file($arquivo)) {
            Log::erro("Rota " . $route->getRoute() . ": view $arquivo não encontrada.");
            $this->responderErro(HttpResponse::MENSAGEM_ERRO_INTERNO, HttpStatus::INTERNAL_SERVER_ERROR);
            return;
        }
        include $arquivo;
    }

    /**
     * Responde 404: JSON nas rotas /api, senão a tela de fallback.
     */
    private function processNaoEncontrado() {
        if ($this->request->isApi() || $this->fallback === null) {
            $this->responderErro("Recurso não encontrado.", HttpStatus::NOT_FOUND);
            return;
        }
        http_response_code(HttpStatus::NOT_FOUND);
        $this->processView($this->fallback);
    }

    /**
     * Indica se o caminho pedido é da conta do cliente na loja (/conta/...).
     */
    private function isAreaConta() {
        $caminho = $this->request->getCaminho();
        return $caminho === self::PREFIXO_CONTA || str_starts_with($caminho, self::PREFIXO_CONTA . "/");
    }

    /**
     * Sem login: tela redireciona para o login da área (a do cliente volta para a página pedida), API responde 401.
     */
    private function processNaoAutorizado($route) {
        if ($route->getType() === Route::TYPE_VIEW && $route->isCliente()) {
            header("Location: " . self::ROTA_CONTA_ENTRAR . "?voltar=" . rawurlencode($this->request->getCaminhoComQuery()), true, 302);
            return;
        }
        // Senha (ou "Manter conectado") conferida, falta o código das duas etapas: a tela do painel vai pedir o código.
        if ($route->getType() === Route::TYPE_VIEW && $route->isAdmin() && Sessao::getIdPendente() !== null) {
            header("Location: " . self::ROTA_LOGIN_CODIGO, true, 302);
            return;
        }
        if ($route->getType() === Route::TYPE_VIEW) {
            header("Location: " . self::ROTA_LOGIN, true, 302);
            return;
        }
        $this->responderErro("Faça login para continuar.", HttpStatus::UNAUTHORIZED);
    }

    /**
     * Logado com o tipo errado (cliente no painel ou administrador na conta da loja): tela volta para a vitrine, API responde 403.
     */
    private function processAcessoNegado($route) {
        if ($route->getType() === Route::TYPE_VIEW) {
            header("Location: /", true, 302);
            return;
        }
        if ($route->isCliente()) {
            $this->responderErro("Acesso restrito a clientes.", HttpStatus::FORBIDDEN);
            return;
        }
        $this->responderErro("Acesso restrito ao administrador.", HttpStatus::FORBIDDEN);
    }

    /**
     * Administrador sem a permissão da área (papel Operador numa área só do Dono): tela volta para o painel, API responde 403.
     */
    private function processPermissaoNegada($route) {
        if ($route->getType() === Route::TYPE_VIEW) {
            header("Location: " . self::ROTA_PAINEL, true, 302);
            return;
        }
        $this->responderErro("Você não tem permissão para esta área.", HttpStatus::FORBIDDEN);
    }

    /**
     * Erro em JSON para quem espera JSON; nas telas, a resposta padrão do TratamentoErro (tela de erro ou volta ao formulário).
     */
    private function responderErro($mensagem, $status) {
        if ($this->request->isEsperaJson()) {
            $response = new HttpResponse();
            $response->erro($mensagem, $status);
            return;
        }
        TratamentoErro::responderErro($status);
    }

}
