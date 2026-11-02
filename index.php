<?php

/**
 * Arquivo principal de gerenciamento do site.
 * @author Walter Felipe Bachmann
 * @since 27 de Out. de 2026
 */

date_default_timezone_set("America/Sao_Paulo");

// Define a função de auto carregamento das classes.
require_once "autoloader.php";
// Carrega as configurações do projeto.
require_once "config.php";
// Define e processa as rotas.
require_once "web.php";
