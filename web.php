<?php

/**
 * Arquivo de mapeamento de rotas do site.
 * @author Walter Felipe Bachmann
 * @since 18/07/2023
 */

$oRoute = new Controller\ControllerRoute();

$oRoute->view("/", "view/view_catalogo.html");
$oRoute->view("/admin/dashboard", "view/view_dashboard.html");
$oRoute->view("/admin/login", "view/view_login.html");

$oRoute->fallback("view/view_404.html");

$oRoute->process();
