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
    private $permissao = null;
    private $prefixo = false;
    private $semCsrf = false;
    private $funcionalidade = null;

    /** Caminho da rota. */
    public function getRoute() {
        return $this->route;
    }

    /** Define o caminho da rota. */
    public function setRoute($route) {
        $this->route = $route;
        return $this;
    }

    /** Tipo da rota (GET, POST ou VIEW). */
    public function getType() {
        return $this->type;
    }

    /** Define o tipo da rota. */
    public function setType($type) {
        $this->type = $type;
        return $this;
    }

    /** Arquivo da view da rota. */
    public function getView() {
        return $this->view;
    }

    /** Define o arquivo da view. */
    public function setView($view) {
        $this->view = $view;
        return $this;
    }

    /** Nome completo do controller. */
    public function getController() {
        return $this->controller;
    }

    /** Define o controller. */
    public function setController($controller) {
        $this->controller = $controller;
        return $this;
    }

    /** Método público do controller. */
    public function getMethod() {
        return $this->method;
    }

    /** Define o método do controller. */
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

    /** Indica se a rota exige administrador. */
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

    /** Indica se a rota exige cliente. */
    public function isCliente() {
        return $this->cliente;
    }

    /**
     * Exige, além do administrador logado (use depois do ->admin()), a permissão da área (ModelUsuario::AREA_*): o administrador
     * cujo papel não tem a área recebe 403 na API e volta para o painel na tela.
     */
    public function permissao($area) {
        $this->permissao = $area;
        return $this;
    }

    /** Área exigida do papel do administrador, ou null. */
    public function getPermissao() {
        return $this->permissao;
    }

    /**
     * Dispensa o token CSRF num POST: só para webhooks de provedores, que se autenticam pela própria assinatura (conferida
     * no controller). Nunca use em rota chamada pelo navegador.
     */
    public function semCsrf() {
        $this->semCsrf = true;
        return $this;
    }

    /** Indica se a rota dispensa o token CSRF. */
    public function isSemCsrf() {
        return $this->semCsrf;
    }

    /**
     * Liga a rota a uma funcionalidade opcional (ModelFuncionalidade::CHAVE_*): desligada (ou com uma dependência desligada), a rota
     * responde 404 antes de qualquer outra conferência (login, permissão, CSRF), como se não existisse.
     */
    public function funcionalidade($chave) {
        $this->funcionalidade = $chave;
        return $this;
    }

    /** Chave da funcionalidade opcional ligada à rota, ou null. */
    public function getFuncionalidade() {
        return $this->funcionalidade;
    }

    /**
     * Marca a rota como de prefixo: atende todo caminho debaixo do caminho da rota (que termina em "/"); o caminho exato tem prioridade.
     */
    public function prefixo() {
        $this->prefixo = true;
        return $this;
    }

    /** Indica se a rota atende todo o caminho debaixo do prefixo. */
    public function isPrefixo() {
        return $this->prefixo;
    }

    /**
     * Indica se o caminho pedido está debaixo do prefixo da rota (só rotas de prefixo; o prefixo sozinho não conta).
     */
    public function isCaminhoDoPrefixo($caminho) {
        return $this->prefixo && strlen($caminho) > strlen($this->route) && str_starts_with($caminho, $this->route);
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
