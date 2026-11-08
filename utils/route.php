<?php

namespace Utils;

/**
 * Especificações para mapeamento das requisições.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class Route {

    const TYPE_GET = 1;
    const TYPE_POST = 2;
    const TYPE_VIEW = 3;

    private $route;
    private $type;
    private $view;
    private $controller;
    private $method;
    private $admin = false;
    private $cliente = false;

    public function getRoute() {
        return $this->route;
    }

    public function setRoute($route) {
        $this->route = $route;
        return $this;
    }

    public function getType() {
        return $this->type;
    }

    public function setType($type) {
        $this->type = $type;
        return $this;
    }

    public function getView() {
        return $this->view;
    }

    public function setView($view) {
        $this->view = $view;
        return $this;
    }

    public function getController() {
        return $this->controller;
    }

    public function setController($controller) {
        $this->controller = $controller;
        return $this;
    }

    public function getMethod() {
        return $this->method;
    }

    public function setMethod($method) {
        $this->method = $method;
        return $this;
    }

    /**
     * Marca a rota como restrita ao administrador logado.
     */
    public function admin() {
        $this->admin = true;
        return $this;
    }

    public function isAdmin() {
        return $this->admin;
    }

    /**
     * Marca a rota como restrita ao cliente logado (conta da loja); administrador não passa.
     */
    public function cliente() {
        $this->cliente = true;
        return $this;
    }

    public function isCliente() {
        return $this->cliente;
    }

    /**
     * Indica se a rota atende o método HTTP: GET e VIEW atendem GET/HEAD, POST atende POST.
     */
    public function isMetodoAceito($metodo) {
        if ($this->type === self::TYPE_POST) {
            return $metodo === "POST";
        }
        return $metodo === "GET" || $metodo === "HEAD";
    }

}
