<?php

namespace Utils;

/**
 * Especificações para mapeamento das requisições.
 * @author Walter Felipe Bachmann
 */
class Route {

    private $route;
    private $type;
    private $view;
    private $controller;
    private $method;

    const TYPE_GET  = 1;
    const TYPE_POST = 2;
    const TYPE_VIEW = 3;

    public function getRoute() {
        return $this->route;
    }

    public function getType() {
        return $this->type;
    }

    public function getView() {
        return $this->view;
    }

    public function getController() {
        return $this->controller;
    }

    public function getMethod() {
        return $this->method;
    }

    public function setRoute($route) {
        $this->route = $route;
        return $this;
    }

    public function setType($type) {
        $this->type = $type;
        return $this;
    }

    public function setView($view) {
        $this->view = $view;
        return $this;
    }

    public function setController($controller) {
        $this->controller = $controller;
        return $this;
    }

    public function setMethod($method) {
        $this->method = $method;
        return $this;
    }

}