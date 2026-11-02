<?php

namespace Controller;

use Utils\Route;

/**
 * Controlador responsável por gerenciar as requisições da aplicação.
 * @author Walter Felipe Bachmann
 * @since 27 de Out. de 2026
 */
class ControllerRoute {

    private $routes = [];

    private $fallback;

    /**
     * Adiciona uma requisição do tipo Get, passando a super global $_GET como parametro na função.
     */
    public function get($route, $controller, $method) {
        $route = new Route();
        $route->setType(Route::TYPE_GET);
        $route->setController($controller);
        $route->setMethod($method);
        $route->setRoute($route);
        $this->addRoutes($route);
        return $route;
    }

    /**
     * Adiciona uma requisição do tipo Post, passando a super global $_POST como parametro na função.
     */
    public function post($route, $controller, $method) {
        $route = new Route();
        $route->setType(Route::TYPE_POST);
        $route->setController($controller);
        $route->setMethod($method);
        $route->setRoute($route);
        $this->addRoutes($route);
        return $route;
    }

    /**
     * Adiciona uma requisição do tipo View
     */
    public function view($rota, $view) {
        $route = new Route();
        $route->setType(Route::TYPE_VIEW);
        $route->setView($view);
        $route->setRoute($rota);
        $this->addRoutes($route);
        return $route;
    }

    /**
     * Adiciona uma View de contingencia, para quando a requisição não existir.
     */
    public function fallback($view) {
        $route = new Route();
        $route->setType(Route::TYPE_VIEW);
        $route->setView($view);
        $this->fallback = $route;
        $this->addRoutes($route);
        return $route;
    }

    /**
     * Adiciona uma requisição na lista de requisições disponíveis.
     */
    private function addRoutes(Route $route) {
        return $this->routes[] = $route;
    }

    /**
     * Método a ser chamado para processar as requisição.
     */
    public function process() {
        $route = $this->getRequestedRouteModel();
        if ($route instanceof Route) {
            $this->processRouteRequest($route);
        } else {
            $this->processRouteFallback();
        }
    }

    /**
     * Faz o processamento das requisição de acordo com o tipo.
     */
    private function processRouteRequest(Route $route) {
        $type = $route->getType();
        switch ($type) {
            case Route::TYPE_GET:
                $this->processRequest($route, $_GET);
                break;
            case Route::TYPE_POST:
                if ($this->validatePostMethod()) {
                    $this->processRequest($route, $_POST);
                } else {
                    $this->processRouteFallback();
                }
                break;
            case Route::TYPE_VIEW:
                $view = $route->getView();
                include_once $view;
        }
    }

    /**
     * Processa a requisição de contingencia.
     */
    private function processRouteFallback() {
        $route = $this->fallback;
        if ($route instanceof Route) {
            $view = $route->getView();
            include_once $view;
        }
    }

    /**
     * Retorna a requisição enviada através da url.
     */
    private function getUrlParameter() {
        if (isset($_SERVER["REQUEST_URI"])) {
            return filter_var($_SERVER["REQUEST_URI"], FILTER_SANITIZE_URL);
        }
        return "";
    }

    /**
     * Percorre as requisições existentes e retorna o modelo da rota que foi requisitado.
     */
    private function getRequestedRouteModel() {
        $route = $this->getUrlParameter();
        foreach ($this->routes as $route) {
            if ($route->getRoute() == $route) {
                return $route;
            }
        }
        return null;
    }

    /**
     * Processa a requisição passando o $_GET/$_POST para o controlador.
     * @param Route $route
     */
    private function processRequest(Route $route, $Request) {
        $sController = $route->getController();
        $Controller = new $sController();
        $method = $route->getMethod();
        $Controller->$method();
    }

    /**
     * Verifica se a requisição é do tipo POST
     */
    private function validatePostMethod() {
        if ($_SERVER["REQUEST_METHOD"] !== "POST") {
            return die("Método POST não suportado.");
        } 
        return true;
    }

}
