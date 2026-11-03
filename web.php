<?php

/**
 * Mapeamento das rotas da aplicação: telas (view) e API (get/post).
 * Rotas marcadas com ->admin() exigem administrador logado; todo POST exige token CSRF.
 * @author Walter Felipe Bachmann
 * @since 18/07/2023
 */

use Controller\ControllerBanner;
use Controller\ControllerCor;
use Controller\ControllerDashboard;
use Controller\ControllerEstoque;
use Controller\ControllerHome;
use Controller\ControllerLogin;
use Controller\ControllerLoja;
use Controller\ControllerModelo;
use Controller\ControllerProduto;
use Controller\ControllerRoute;
use Controller\ControllerSenha;
use Controller\ControllerTamanho;
use Controller\ControllerUsuario;

$rotas = new ControllerRoute();

// Telas
$rotas->view("/", "view/view_catalogo.html");
$rotas->view("/admin/login", "view/view_login.html");
$rotas->view("/admin/dashboard", "view/view_dashboard.html")->admin();

// Login (formulário nativo) e sessão
$rotas->post("/admin/login", ControllerLogin::class, "autenticar");
$rotas->post("/admin/sair", ControllerLogin::class, "sair");
$rotas->get("/api/sessao/token", ControllerLogin::class, "token");

// Recuperação de senha (mesma tela do login; o componente escolhe o formulário pelo caminho)
$rotas->view("/admin/recuperar-senha", "view/view_login.html");
$rotas->post("/admin/recuperar-senha", ControllerSenha::class, "recuperar");
$rotas->view("/admin/redefinir-senha", "view/view_login.html");
$rotas->post("/admin/redefinir-senha", ControllerSenha::class, "redefinir");

// Vitrine pública
$rotas->get("/api/catalogo/produtos", ControllerHome::class, "produtos");

// Banner da vitrine: leitura pública, edição só do administrador
$rotas->get("/api/banner", ControllerBanner::class, "obter");
$rotas->post("/api/banner/salvar", ControllerBanner::class, "salvar")->admin();

// Dados da loja (nome, localização, logo, cor principal, filtros, WhatsApp e modal do produto): leitura pública, edição só do administrador
$rotas->get("/api/loja", ControllerLoja::class, "obter");
$rotas->post("/api/loja/salvar", ControllerLoja::class, "salvar")->admin();
$rotas->post("/api/loja/filtros", ControllerLoja::class, "salvarFiltros")->admin();
$rotas->post("/api/loja/whatsapp", ControllerLoja::class, "salvarWhatsapp")->admin();
$rotas->post("/api/loja/modal", ControllerLoja::class, "salvarModal")->admin();

// Opções: leitura pública (filtros da vitrine), escrita só do administrador
$rotas->get("/api/tamanhos", ControllerTamanho::class, "listar");
$rotas->post("/api/tamanhos/salvar", ControllerTamanho::class, "salvar")->admin();
$rotas->post("/api/tamanhos/remover", ControllerTamanho::class, "remover")->admin();

$rotas->get("/api/cores", ControllerCor::class, "listar");
$rotas->post("/api/cores/salvar", ControllerCor::class, "salvar")->admin();
$rotas->post("/api/cores/remover", ControllerCor::class, "remover")->admin();

$rotas->get("/api/modelos", ControllerModelo::class, "listar");
$rotas->post("/api/modelos/salvar", ControllerModelo::class, "salvar")->admin();
$rotas->post("/api/modelos/remover", ControllerModelo::class, "remover")->admin();

// Painel: produtos, estoque e visão geral
$rotas->get("/api/produtos", ControllerProduto::class, "listar")->admin();
$rotas->post("/api/produtos/cadastrar", ControllerProduto::class, "cadastrar")->admin();
$rotas->post("/api/produtos/alterar", ControllerProduto::class, "alterar")->admin();
$rotas->post("/api/produtos/remover", ControllerProduto::class, "remover")->admin();

$rotas->get("/api/estoque", ControllerEstoque::class, "listar")->admin();
$rotas->post("/api/estoque/movimentar", ControllerEstoque::class, "movimentar")->admin();

$rotas->get("/api/painel/resumo", ControllerDashboard::class, "resumo")->admin();
$rotas->get("/api/painel/alertas", ControllerDashboard::class, "alertas")->admin();
$rotas->get("/api/painel/recentes", ControllerDashboard::class, "recentes")->admin();

// Usuários
$rotas->get("/api/usuarios/atual", ControllerUsuario::class, "atual")->admin();
$rotas->post("/api/usuarios/cadastrar", ControllerUsuario::class, "cadastrar")->admin();
$rotas->post("/api/usuarios/alterar-nome", ControllerUsuario::class, "alterarNome")->admin();
$rotas->post("/api/usuarios/alterar-senha", ControllerUsuario::class, "alterarSenha")->admin();

$rotas->fallback("view/view_404.html");

$rotas->process();
