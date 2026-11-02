<?php

/**
 * Mapeamento das rotas da aplicação: telas (view) e API (get/post).
 * Rotas marcadas com ->admin() exigem usuário logado; todo POST exige token CSRF.
 * @author Walter Felipe Bachmann
 * @since 18/07/2023
 */

use Controller\ControllerRoute;

$rotas = new ControllerRoute();

$rotas->view("/", "view/view_catalogo.html");
$rotas->view("/admin/login", "view/view_login.html");
$rotas->view("/admin/dashboard", "view/view_dashboard.html")->admin();

$rotas->fallback("view/view_404.html");

$rotas->process();
