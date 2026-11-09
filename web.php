<?php

/**
 * Mapeamento das rotas da aplicação: telas (view) e API (get/post).
 * Rotas marcadas com ->admin() exigem administrador logado, e com ->cliente(), cliente logado; todo POST exige token CSRF.
 * @author Walter Felipe Bachmann
 * @since 18/07/2023
 */

$rotas = new Controller\ControllerRoute();

// Telas
$rotas->view("/", "view/view_catalogo.php");
$rotas->view("/sacola", "view/view_sacola.php");
$rotas->view("/checkout", "view/view_checkout.php")->cliente();
$rotas->view("/termos", "view/view_paginas.php");
$rotas->view("/privacidade", "view/view_paginas.php");
$rotas->view("/trocas", "view/view_paginas.php");
$rotas->view("/entrega", "view/view_paginas.php");
$rotas->view("/contato", "view/view_paginas.php");
$rotas->view("/admin/login", "view/view_login.php");
$rotas->view("/admin/dashboard", "view/view_dashboard.php")->admin();

// Login (formulário nativo) e sessão
$rotas->post("/admin/login", "Controller\ControllerLogin", "autenticar");
// Segunda etapa do administrador com duas etapas ativas (mesma tela do login): código do aplicativo ou de recuperação
$rotas->view("/admin/login/codigo", "view/view_login.php");
$rotas->post("/admin/login/codigo", "Controller\ControllerLogin", "conferirCodigo");
$rotas->post("/admin/sair", "Controller\ControllerLogin", "sair");
$rotas->get("/api/sessao/token", "Controller\ControllerLogin", "token");

// Recuperação de senha (mesma tela do login; o componente escolhe o formulário pelo caminho)
$rotas->view("/admin/recuperar-senha", "view/view_login.php");
$rotas->post("/admin/recuperar-senha", "Controller\ControllerSenha", "recuperar");
$rotas->view("/admin/redefinir-senha", "view/view_login.php");
$rotas->post("/admin/redefinir-senha", "Controller\ControllerSenha", "redefinir");

// Conta do cliente na loja (formulários nativos; o <app-conta> escolhe o formulário pelo caminho)
$rotas->view("/conta/entrar", "view/view_conta.php");
$rotas->post("/conta/entrar", "Controller\ControllerCliente", "autenticar");
$rotas->post("/conta/sair", "Controller\ControllerCliente", "sair");
$rotas->view("/conta/cadastro", "view/view_conta.php");
$rotas->post("/conta/cadastro", "Controller\ControllerCliente", "cadastrar");
$rotas->view("/conta/verificar", "view/view_conta.php");
$rotas->post("/conta/verificar", "Controller\ControllerCliente", "verificar");
$rotas->view("/conta/recuperar-senha", "view/view_conta.php");
$rotas->post("/conta/recuperar-senha", "Controller\ControllerSenha", "recuperarConta");
$rotas->view("/conta/redefinir-senha", "view/view_conta.php");
$rotas->post("/conta/redefinir-senha", "Controller\ControllerSenha", "redefinirConta");
$rotas->view("/conta/pedidos", "view/view_pedidos.php")->cliente();
$rotas->view("/conta/pedido", "view/view_pedidos.php")->cliente();
$rotas->get("/api/clientes/atual", "Controller\ControllerCliente", "atual")->cliente();
$rotas->post("/api/clientes/reenviar-verificacao", "Controller\ControllerCliente", "reenviarVerificacao")->cliente();

// Vitrine pública
$rotas->get("/api/catalogo/produtos", "Controller\ControllerHome", "produtos");

// Sacola do visitante (cookie LUCISACOLA, sem login); o cookie só nasce na primeira inclusão
$rotas->get("/api/sacola", "Controller\ControllerSacola", "listar");
$rotas->post("/api/sacola/adicionar", "Controller\ControllerSacola", "adicionar");
$rotas->post("/api/sacola/alterar", "Controller\ControllerSacola", "alterar");
$rotas->post("/api/sacola/remover", "Controller\ControllerSacola", "remover");

// Frete: cotação pública da sacola (itens lidos do cookie no servidor); transportadoras só no painel
$rotas->post("/api/frete/cotar", "Controller\ControllerFrete", "cotar");
$rotas->get("/api/cep", "Controller\ControllerFrete", "cep");
$rotas->get("/api/transportadoras", "Controller\ControllerTransportadora", "listar")->admin();
$rotas->post("/api/transportadoras/salvar", "Controller\ControllerTransportadora", "salvar")->admin();
$rotas->post("/api/transportadoras/remover", "Controller\ControllerTransportadora", "remover")->admin();

// Pedidos do cliente logado (criar exige e-mail confirmado; preços, frete e estoque conferidos no servidor)
$rotas->get("/api/pedidos", "Controller\ControllerPedido", "listar")->cliente();
$rotas->get("/api/pedidos/detalhe", "Controller\ControllerPedido", "detalhe")->cliente();
$rotas->post("/api/pedidos/criar", "Controller\ControllerPedido", "criar")->cliente();
$rotas->post("/api/pedidos/arrependimento", "Controller\ControllerPedido", "arrepender")->cliente();

// Pedidos no painel: lista paginada (busca, situação, período) e detalhe com a linha do tempo e os e-mails, só do administrador
$rotas->get("/api/pedidos/painel", "Controller\ControllerPedido", "listarPainel")->admin();
$rotas->get("/api/pedidos/painel/detalhe", "Controller\ControllerPedido", "detalharPainel")->admin();
$rotas->get("/api/pedidos/painel/csv", "Controller\ControllerPedido", "exportarCsv")->admin();

// Ações do painel sobre o pedido: cada uma é uma transição condicional da máquina de estados (ModelPedido::getAcoes)
$rotas->post("/api/pedidos/painel/confirmar", "Controller\ControllerPedido", "confirmar")->admin();
$rotas->post("/api/pedidos/painel/liberar", "Controller\ControllerPedido", "liberar")->admin();
$rotas->post("/api/pedidos/painel/separar", "Controller\ControllerPedido", "separar")->admin();
$rotas->post("/api/pedidos/painel/postar", "Controller\ControllerPedido", "postar")->admin();
$rotas->post("/api/pedidos/painel/entregar", "Controller\ControllerPedido", "entregar")->admin();
$rotas->post("/api/pedidos/painel/nota", "Controller\ControllerPedido", "nota")->admin();
$rotas->post("/api/pedidos/painel/cancelar", "Controller\ControllerPedido", "cancelar")->admin();
$rotas->post("/api/pedidos/painel/devolucao", "Controller\ControllerPedido", "devolucao")->admin();
$rotas->post("/api/pedidos/painel/estornar", "Controller\ControllerPedido", "estornar")->admin();

// Devolução por arrependimento: o cliente solicita (recibo com protocolo) e o painel conduz (receber, avaliar os itens, recusar)
$rotas->post("/api/pedidos/painel/receber-devolucao", "Controller\ControllerPedido", "receberDevolucao")->admin();
$rotas->post("/api/pedidos/painel/avaliar-devolucao", "Controller\ControllerPedido", "avaliarDevolucao")->admin();
$rotas->post("/api/pedidos/painel/recusar-devolucao", "Controller\ControllerPedido", "recusarDevolucao")->admin();

// Pagamento: meios disponíveis no checkout (público, só id, tipo e nome); contas bancárias e meios só no painel
$rotas->get("/api/recebimentos", "Controller\ControllerRecebimento", "disponiveis");
$rotas->get("/api/recebimentos/todos", "Controller\ControllerRecebimento", "listar")->admin();
$rotas->post("/api/recebimentos/salvar", "Controller\ControllerRecebimento", "salvar")->admin();
$rotas->post("/api/recebimentos/remover", "Controller\ControllerRecebimento", "remover")->admin();
$rotas->get("/api/contas", "Controller\ControllerConta", "listar")->admin();
$rotas->post("/api/contas/salvar", "Controller\ControllerConta", "salvar")->admin();
$rotas->post("/api/contas/remover", "Controller\ControllerConta", "remover")->admin();

// E-mails dos pedidos: lista (padrão: pendentes e com falha) e reenvio, só no painel
$rotas->get("/api/notificacoes", "Controller\ControllerNotificacao", "listar")->admin();
$rotas->post("/api/notificacoes/reenviar", "Controller\ControllerNotificacao", "reenviar")->admin();

// Auditoria do painel (só leitura, só administrador): lista paginada com filtros, detalhe com antes e depois e autores do filtro
$rotas->get("/api/auditoria", "Controller\ControllerAuditoria", "listar")->admin();
$rotas->get("/api/auditoria/detalhe", "Controller\ControllerAuditoria", "detalhe")->admin();
$rotas->get("/api/auditoria/autores", "Controller\ControllerAuditoria", "autores")->admin();

// Banner da vitrine: leitura pública, edição só do administrador
$rotas->get("/api/banner", "Controller\ControllerBanner", "obter");
$rotas->post("/api/banner/salvar", "Controller\ControllerBanner", "salvar")->admin();

// Dados da loja (nome, localização, logo, cor principal, filtros, redes sociais, dados legais, card e modal do produto): leitura pública, edição só do administrador
$rotas->get("/api/loja", "Controller\ControllerLoja", "obter");
$rotas->get("/api/loja/completa", "Controller\ControllerLoja", "obterCompleta")->admin();
$rotas->post("/api/loja/paginas", "Controller\ControllerLoja", "salvarPaginas")->admin();
$rotas->post("/api/loja/salvar", "Controller\ControllerLoja", "salvar")->admin();
$rotas->post("/api/loja/filtros", "Controller\ControllerLoja", "salvarFiltros")->admin();
$rotas->post("/api/loja/redes", "Controller\ControllerLoja", "salvarRedes")->admin();
$rotas->post("/api/loja/legais", "Controller\ControllerLoja", "salvarLegais")->admin();
$rotas->post("/api/loja/card", "Controller\ControllerLoja", "salvarCard")->admin();
$rotas->post("/api/loja/modal", "Controller\ControllerLoja", "salvarModal")->admin();

// Páginas institucionais (termos, privacidade, trocas, entrega e contato): leitura pública por slug da lista fixa, edição do texto só do administrador
$rotas->get("/api/paginas", "Controller\ControllerPagina", "obter");
$rotas->get("/api/paginas/todas", "Controller\ControllerPagina", "listar")->admin();
$rotas->post("/api/paginas/salvar", "Controller\ControllerPagina", "salvar")->admin();
$rotas->post("/api/paginas/ativar", "Controller\ControllerPagina", "ativar")->admin();

// Opções: leitura pública (filtros da vitrine), escrita só do administrador
$rotas->get("/api/tamanhos", "Controller\ControllerTamanho", "listar");
$rotas->post("/api/tamanhos/salvar", "Controller\ControllerTamanho", "salvar")->admin();
$rotas->post("/api/tamanhos/remover", "Controller\ControllerTamanho", "remover")->admin();

$rotas->get("/api/cores", "Controller\ControllerCor", "listar");
$rotas->post("/api/cores/salvar", "Controller\ControllerCor", "salvar")->admin();
$rotas->post("/api/cores/remover", "Controller\ControllerCor", "remover")->admin();

$rotas->get("/api/modelagens", "Controller\ControllerModelagem", "listar");
$rotas->post("/api/modelagens/salvar", "Controller\ControllerModelagem", "salvar")->admin();
$rotas->post("/api/modelagens/remover", "Controller\ControllerModelagem", "remover")->admin();

// Painel: produtos, estoque e visão geral
$rotas->get("/api/produtos", "Controller\ControllerProduto", "listar")->admin();
$rotas->post("/api/produtos/cadastrar", "Controller\ControllerProduto", "cadastrar")->admin();
$rotas->post("/api/produtos/alterar", "Controller\ControllerProduto", "alterar")->admin();
$rotas->post("/api/produtos/remover", "Controller\ControllerProduto", "remover")->admin();

$rotas->get("/api/estoque", "Controller\ControllerEstoque", "listar")->admin();
$rotas->post("/api/estoque/movimentar", "Controller\ControllerEstoque", "movimentar")->admin();
$rotas->post("/api/estoque/remover", "Controller\ControllerEstoque", "remover")->admin();

$rotas->get("/api/painel/resumo", "Controller\ControllerDashboard", "resumo")->admin();
$rotas->get("/api/painel/alertas", "Controller\ControllerDashboard", "alertas")->admin();
$rotas->get("/api/painel/pedidos-parados", "Controller\ControllerDashboard", "pedidosParados")->admin();
$rotas->get("/api/painel/estornos", "Controller\ControllerDashboard", "estornosPendentes")->admin();
$rotas->get("/api/painel/recentes", "Controller\ControllerDashboard", "recentes")->admin();

// Usuários
$rotas->get("/api/usuarios/atual", "Controller\ControllerUsuario", "atual")->admin();
$rotas->post("/api/usuarios/cadastrar", "Controller\ControllerUsuario", "cadastrar")->admin();
$rotas->post("/api/usuarios/alterar-nome", "Controller\ControllerUsuario", "alterarNome")->admin();
$rotas->post("/api/usuarios/alterar-senha", "Controller\ControllerUsuario", "alterarSenha")->admin();
$rotas->post("/api/usuarios/duas-etapas/iniciar", "Controller\ControllerUsuario", "iniciarDuasEtapas")->admin();
$rotas->post("/api/usuarios/duas-etapas/ativar", "Controller\ControllerUsuario", "ativarDuasEtapas")->admin();
$rotas->post("/api/usuarios/duas-etapas/codigos", "Controller\ControllerUsuario", "gerarCodigos")->admin();
$rotas->post("/api/usuarios/duas-etapas/desativar", "Controller\ControllerUsuario", "desativarDuasEtapas")->admin();

$rotas->fallback("view/view_404.php");

$rotas->process();
