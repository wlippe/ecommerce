<?php

/**
 * Mapeamento das rotas da aplicação: telas (view) e API (get/post).
 * Rotas marcadas com ->admin() exigem administrador logado (->permissao("area") também exige a área do papel dele), e com ->cliente(), cliente logado; todo POST exige token CSRF.
 * @author Walter Felipe Bachmann
 * @since 18/07/2023
 */

$rotas = new Controller\ControllerRoute();

// Telas
$rotas->view("/", "view/view_catalogo.php");
$rotas->view("/carrinho", "view/view_carrinho.php");
// Página do produto: /produto/<slug>-<id>; a view confere o id (404 ou 301 para o caminho certo)
$rotas->viewPrefixo("/produto/", "view/view_produto.php");
$rotas->view("/checkout", "view/view_checkout.php")->cliente();
$rotas->view("/termos", "view/view_paginas.php")->funcionalidade("paginas");
$rotas->view("/privacidade", "view/view_paginas.php")->funcionalidade("paginas");
$rotas->view("/trocas", "view/view_paginas.php")->funcionalidade("paginas");
$rotas->view("/entrega", "view/view_paginas.php")->funcionalidade("paginas");
$rotas->view("/contato", "view/view_paginas.php")->funcionalidade("paginas");
// SEO (E38): robots.txt e sitemap.xml pelo roteador (.txt e .xml não são estáticos públicos)
$rotas->get("/robots.txt", "Controller\ControllerHome", "robots");
$rotas->get("/sitemap.xml", "Controller\ControllerHome", "sitemap");
// Perguntas frequentes (E43): a tela responde 404 sem pergunta ativa. Para desligar a funcionalidade, tire esta rota e as de /api/perguntas.
$rotas->view("/perguntas", "view/view_paginas.php")->funcionalidade("perguntas");
$rotas->view("/admin/login", "view/view_login.php");
$rotas->view("/admin/dashboard", "view/view_dashboard.php")->admin()->permissao(Model\ModelUsuario::AREA_DASHBOARD);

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
$rotas->view("/conta", "view/view_pedidos.php")->cliente();
$rotas->view("/conta/confirmar-email", "view/view_conta.php");
$rotas->post("/conta/confirmar-email", "Controller\ControllerCliente", "confirmarEmail");
$rotas->view("/conta/pedidos", "view/view_pedidos.php")->cliente();
$rotas->view("/conta/pedido", "view/view_pedidos.php")->cliente();
$rotas->get("/api/clientes/atual", "Controller\ControllerCliente", "atual")->cliente();
$rotas->post("/api/clientes/reenviar-verificacao", "Controller\ControllerCliente", "reenviarVerificacao")->cliente();
$rotas->post("/api/clientes/alterar-dados", "Controller\ControllerCliente", "alterarDados")->cliente();
$rotas->post("/api/clientes/alterar-senha", "Controller\ControllerCliente", "alterarSenha")->cliente();
$rotas->post("/api/clientes/alterar-email", "Controller\ControllerCliente", "alterarEmail")->cliente();

// Direitos do titular (LGPD): baixar os próprios dados (arquivo JSON) e excluir a conta (anonimiza; os pedidos ficam)
$rotas->get("/api/clientes/exportar", "Controller\ControllerCliente", "exportar")->cliente();
$rotas->post("/api/clientes/excluir", "Controller\ControllerCliente", "excluir")->cliente();

// Endereços salvos do cliente logado (até 5, um só padrão); o pedido guarda a própria fotografia do endereço
$rotas->get("/api/enderecos", "Controller\ControllerEndereco", "listar")->cliente()->funcionalidade("enderecos");
$rotas->post("/api/enderecos/salvar", "Controller\ControllerEndereco", "salvar")->cliente()->funcionalidade("enderecos");
$rotas->post("/api/enderecos/remover", "Controller\ControllerEndereco", "remover")->cliente()->funcionalidade("enderecos");

// E51 (favoritos e aviso de reposição; funcionalidade isolada: para desligar, tire este bloco, a chamada do ControllerEstoque e os blocos "E51" dos templates)
// Favoritos do cliente logado (o coração do card e da página do produto; a tela /conta/favoritos mostra os publicados)
$rotas->view("/conta/favoritos", "view/view_pedidos.php")->cliente()->funcionalidade("favoritos");
$rotas->get("/api/favoritos", "Controller\ControllerFavorito", "listar")->cliente()->funcionalidade("favoritos");
$rotas->get("/api/favoritos/produtos", "Controller\ControllerFavorito", "produtos")->cliente()->funcionalidade("favoritos");
$rotas->post("/api/favoritos/adicionar", "Controller\ControllerFavorito", "adicionar")->cliente()->funcionalidade("favoritos");
$rotas->post("/api/favoritos/remover", "Controller\ControllerFavorito", "remover")->cliente()->funcionalidade("favoritos");
// "Avise-me quando chegar": pedido do cliente com e-mail confirmado; o disparo é do ControllerEstoque (entrada ou ajuste que devolve o disponível)
$rotas->get("/api/avisos", "Controller\ControllerAviso", "listar")->cliente()->funcionalidade("reposicao");
$rotas->post("/api/avisos/criar", "Controller\ControllerAviso", "criar")->cliente()->funcionalidade("reposicao");
$rotas->post("/api/avisos/cancelar", "Controller\ControllerAviso", "cancelar")->cliente()->funcionalidade("reposicao");
// Descadastro pelo link do e-mail, sem login: a tela só mostra o botão (POST nativo), para leitores de link não cancelarem sozinhos
$rotas->view("/conta/aviso/cancelar", "view/view_conta.php")->funcionalidade("reposicao");
$rotas->post("/conta/aviso/cancelar", "Controller\ControllerAviso", "cancelarPorLink")->funcionalidade("reposicao");

// E55 (newsletter; funcionalidade isolada: para desligar, tire este bloco)
// Inscrição com consentimento (resposta sempre 204) e confirmação pelo link do e-mail: a tela só mostra o botão (POST nativo), para leitores de link não confirmarem sozinhos
$rotas->post("/api/newsletter/inscrever", "Controller\ControllerInscricao", "inscrever")->funcionalidade("newsletter");
$rotas->view("/newsletter/confirmar", "view/view_conta.php")->funcionalidade("newsletter");
$rotas->post("/newsletter/confirmar", "Controller\ControllerInscricao", "confirmar")->funcionalidade("newsletter");
// Descadastro pelo link de qualquer e-mail (token estável, sem login): a tela só mostra o botão (POST nativo)
$rotas->view("/newsletter/descadastrar", "view/view_conta.php")->funcionalidade("newsletter");
$rotas->post("/newsletter/descadastrar", "Controller\ControllerInscricao", "descadastrar")->funcionalidade("newsletter");
// Preferência do cliente logado em /conta (parte 3)
$rotas->get("/api/newsletter/situacao", "Controller\ControllerInscricao", "situacao")->cliente()->funcionalidade("newsletter");
$rotas->post("/api/newsletter/preferencia", "Controller\ControllerInscricao", "preferencia")->cliente()->funcionalidade("newsletter");
// Painel (parte 4, só o Dono): lista, resumo, CSV e descadastro manual
$rotas->get("/api/newsletter", "Controller\ControllerInscricao", "listarPainel")->admin()->permissao(Model\ModelUsuario::AREA_NEWSLETTER)->funcionalidade("newsletter");
$rotas->get("/api/newsletter/resumo", "Controller\ControllerInscricao", "resumoPainel")->admin()->permissao(Model\ModelUsuario::AREA_NEWSLETTER)->funcionalidade("newsletter");
$rotas->get("/api/newsletter/csv", "Controller\ControllerInscricao", "exportarCsv")->admin()->permissao(Model\ModelUsuario::AREA_NEWSLETTER)->funcionalidade("newsletter");
$rotas->post("/api/newsletter/descadastrar", "Controller\ControllerInscricao", "descadastrarPainel")->admin()->permissao(Model\ModelUsuario::AREA_NEWSLETTER)->funcionalidade("newsletter");

// E56 (campanhas de e-mail, só o Dono; funcionalidade isolada: para desligar, tire este bloco e a chamada enviarCampanhas do ControllerTarefa)
// Só enviam para inscrição confirmada da newsletter; o envio em lotes é da fila das tarefas abaixo
$rotas->get("/api/campanhas", "Controller\ControllerCampanha", "listar")->admin()->permissao(Model\ModelUsuario::AREA_CAMPANHAS)->funcionalidade("campanhas");
$rotas->get("/api/campanhas/previa", "Controller\ControllerCampanha", "previa")->admin()->permissao(Model\ModelUsuario::AREA_CAMPANHAS)->funcionalidade("campanhas");
$rotas->post("/api/campanhas/salvar", "Controller\ControllerCampanha", "salvar")->admin()->permissao(Model\ModelUsuario::AREA_CAMPANHAS)->funcionalidade("campanhas");
$rotas->post("/api/campanhas/iniciar", "Controller\ControllerCampanha", "iniciar")->admin()->permissao(Model\ModelUsuario::AREA_CAMPANHAS)->funcionalidade("campanhas");
$rotas->post("/api/campanhas/cancelar", "Controller\ControllerCampanha", "cancelar")->admin()->permissao(Model\ModelUsuario::AREA_CAMPANHAS)->funcionalidade("campanhas");

// E56 (tarefas agendadas, D28; funcionalidade isolada: para desligar, tire este bloco)
// Chamada pelo cron da hospedagem, sem sessão nem CSRF; o controller confere o segredo do cabeçalho X-Tarefa-Segredo (TAREFA_SEGREDO)
$rotas->post("/api/tarefas/processar", "Controller\ControllerTarefa", "processar")->semCsrf();
// "Processar agora" do painel (D28: enquanto a hospedagem não tem cron): mesma execução, só o Dono, com CSRF
$rotas->post("/api/tarefas/processar-agora", "Controller\ControllerTarefa", "processarAgora")->admin()->permissao(Model\ModelUsuario::AREA_CAMPANHAS)->funcionalidade("campanhas");

// Vitrine pública
$rotas->get("/api/catalogo/produtos", "Controller\ControllerHome", "produtos");
$rotas->get("/api/catalogo/produto", "Controller\ControllerHome", "produto");

// Carrinho do visitante (cookie LUCICARRINHO, sem login); o cookie só nasce na primeira inclusão
$rotas->get("/api/carrinho", "Controller\ControllerCarrinho", "listar");
$rotas->post("/api/carrinho/adicionar", "Controller\ControllerCarrinho", "adicionar");
$rotas->post("/api/carrinho/alterar", "Controller\ControllerCarrinho", "alterar");
$rotas->post("/api/carrinho/remover", "Controller\ControllerCarrinho", "remover");

// Frete: cotação pública do carrinho (itens lidos do cookie no servidor); transportadoras só no painel
$rotas->post("/api/frete/cotar", "Controller\ControllerFrete", "cotar");
$rotas->post("/api/frete/cotar-produto", "Controller\ControllerFrete", "cotarProduto");
$rotas->get("/api/cep", "Controller\ControllerFrete", "cep");
$rotas->get("/api/transportadoras", "Controller\ControllerTransportadora", "listar")->admin()->permissao(Model\ModelUsuario::AREA_TRANSPORTADORAS);
$rotas->post("/api/transportadoras/salvar", "Controller\ControllerTransportadora", "salvar")->admin()->permissao(Model\ModelUsuario::AREA_TRANSPORTADORAS);
$rotas->post("/api/transportadoras/remover", "Controller\ControllerTransportadora", "remover")->admin()->permissao(Model\ModelUsuario::AREA_TRANSPORTADORAS);
// Melhor Envio (E28): situação do token (vencimento) e teste de conexão
$rotas->get("/api/transportadoras/melhor-envio", "Controller\ControllerTransportadora", "situacaoMelhorEnvio")->admin()->permissao(Model\ModelUsuario::AREA_TRANSPORTADORAS)->funcionalidade("melhor_envio");
$rotas->post("/api/transportadoras/melhor-envio/testar", "Controller\ControllerTransportadora", "testarMelhorEnvio")->admin()->permissao(Model\ModelUsuario::AREA_TRANSPORTADORAS)->funcionalidade("melhor_envio");

// Cupons (E52): prévia pública do desconto sobre o carrinho atual (o pedido confere de novo, com o cupom travado); cadastro e usos só do Dono. Para desligar a funcionalidade, tire estas rotas.
$rotas->post("/api/cupons/validar", "Controller\ControllerCupom", "validar")->funcionalidade("cupons");
$rotas->get("/api/cupons", "Controller\ControllerCupom", "listar")->admin()->permissao(Model\ModelUsuario::AREA_CUPONS)->funcionalidade("cupons");
$rotas->post("/api/cupons/salvar", "Controller\ControllerCupom", "salvar")->admin()->permissao(Model\ModelUsuario::AREA_CUPONS)->funcionalidade("cupons");
$rotas->post("/api/cupons/remover", "Controller\ControllerCupom", "remover")->admin()->permissao(Model\ModelUsuario::AREA_CUPONS)->funcionalidade("cupons");
$rotas->get("/api/cupons/resgates", "Controller\ControllerCupom", "resgates")->admin()->permissao(Model\ModelUsuario::AREA_CUPONS)->funcionalidade("cupons");

// Promoções automáticas (E53): cadastro só do Dono (o cálculo no carrinho e no pedido não tem rota própria). Para desligar a funcionalidade, tire estas rotas.
$rotas->get("/api/promocoes", "Controller\ControllerPromocao", "listar")->admin()->permissao(Model\ModelUsuario::AREA_PROMOCOES)->funcionalidade("promocoes");
$rotas->post("/api/promocoes/salvar", "Controller\ControllerPromocao", "salvar")->admin()->permissao(Model\ModelUsuario::AREA_PROMOCOES)->funcionalidade("promocoes");
$rotas->post("/api/promocoes/remover", "Controller\ControllerPromocao", "remover")->admin()->permissao(Model\ModelUsuario::AREA_PROMOCOES)->funcionalidade("promocoes");

// Pedidos do cliente logado (criar exige e-mail confirmado; preços, frete e estoque conferidos no servidor)
$rotas->get("/api/pedidos", "Controller\ControllerPedido", "listar")->cliente();
$rotas->get("/api/pedidos/detalhe", "Controller\ControllerPedido", "detalhe")->cliente();
$rotas->post("/api/pedidos/criar", "Controller\ControllerPedido", "criar")->cliente();
$rotas->post("/api/pedidos/arrependimento", "Controller\ControllerPedido", "arrepender")->cliente();
// PIX automático do pedido: a cobrança do nosso banco (a tela consulta a cada 5 s) e "Gerar PIX novamente" (mesma idempotência)
$rotas->get("/api/pedidos/pagamento", "Controller\ControllerPedido", "pagamento")->cliente();
$rotas->post("/api/pedidos/pix", "Controller\ControllerPedido", "gerarPixNovamente")->cliente();
// Cartão (E25): "Tentar outro cartão" no mesmo pedido depois de uma recusa (token novo do Card Payment Brick, nova cobrança)
$rotas->post("/api/pedidos/cartao", "Controller\ControllerPedido", "pagarCartao")->cliente();
// Webhook do Mercado Pago (confirmação automática do PIX): sem sessão e sem CSRF, autenticado pela assinatura x-signature
$rotas->post("/api/webhook/mercadopago", "Controller\ControllerPedido", "receberWebhook")->semCsrf();

// Pedidos no painel: lista paginada (busca, situação, período) e detalhe com a linha do tempo e os e-mails, só do administrador
$rotas->get("/api/pedidos/painel", "Controller\ControllerPedido", "listarPainel")->admin()->permissao(Model\ModelUsuario::AREA_PEDIDOS);
$rotas->get("/api/pedidos/painel/detalhe", "Controller\ControllerPedido", "detalharPainel")->admin()->permissao(Model\ModelUsuario::AREA_PEDIDOS);
$rotas->get("/api/pedidos/painel/csv", "Controller\ControllerPedido", "exportarCsv")->admin()->permissao(Model\ModelUsuario::AREA_PEDIDOS);

// Ações do painel sobre o pedido: cada uma é uma transição condicional da máquina de estados (ModelPedido::getAcoes)
$rotas->post("/api/pedidos/painel/confirmar", "Controller\ControllerPedido", "confirmar")->admin()->permissao(Model\ModelUsuario::AREA_PEDIDOS);
$rotas->post("/api/pedidos/painel/liberar", "Controller\ControllerPedido", "liberar")->admin()->permissao(Model\ModelUsuario::AREA_PEDIDOS);
$rotas->post("/api/pedidos/painel/separar", "Controller\ControllerPedido", "separar")->admin()->permissao(Model\ModelUsuario::AREA_PEDIDOS);
$rotas->post("/api/pedidos/painel/postar", "Controller\ControllerPedido", "postar")->admin()->permissao(Model\ModelUsuario::AREA_PEDIDOS);
$rotas->post("/api/pedidos/painel/entregar", "Controller\ControllerPedido", "entregar")->admin()->permissao(Model\ModelUsuario::AREA_PEDIDOS);
$rotas->post("/api/pedidos/painel/nota", "Controller\ControllerPedido", "nota")->admin()->permissao(Model\ModelUsuario::AREA_PEDIDOS);
$rotas->post("/api/pedidos/painel/cancelar", "Controller\ControllerPedido", "cancelar")->admin()->permissao(Model\ModelUsuario::AREA_PEDIDOS);
$rotas->post("/api/pedidos/painel/devolucao", "Controller\ControllerPedido", "devolucao")->admin()->permissao(Model\ModelUsuario::AREA_PEDIDOS);
$rotas->post("/api/pedidos/painel/estornar", "Controller\ControllerPedido", "estornar")->admin()->permissao(Model\ModelUsuario::AREA_PEDIDOS);
// PIX automático: relê a order no Mercado Pago e aplica o resultado como o webhook (no máximo uma consulta a cada 10 s)
$rotas->post("/api/pedidos/painel/consultar-pagamento", "Controller\ControllerPedido", "consultarPagamento")->admin()->permissao(Model\ModelUsuario::AREA_PEDIDOS);

// Etiqueta e rastreamento pelo Melhor Envio (E29), na área de Pedidos (o Operador posta os pedidos): gerar (carrinho → compra com o
// saldo → geração; também "Tentar novamente"), imprimir (URL do PDF), cancelar antes da postagem e consultar o rastreio. O cliente
// confere o rastreio ao abrir o pedido (limite de frequência) e o webhook assinado aplica postado/entregue. Para desligar, tire estas rotas.
$rotas->post("/api/pedidos/painel/etiqueta/gerar", "Controller\ControllerEntrega", "gerarEtiqueta")->admin()->permissao(Model\ModelUsuario::AREA_PEDIDOS)->funcionalidade("etiqueta");
$rotas->post("/api/pedidos/painel/etiqueta/imprimir", "Controller\ControllerEntrega", "imprimirEtiqueta")->admin()->permissao(Model\ModelUsuario::AREA_PEDIDOS);
$rotas->post("/api/pedidos/painel/etiqueta/cancelar", "Controller\ControllerEntrega", "cancelarEtiqueta")->admin()->permissao(Model\ModelUsuario::AREA_PEDIDOS);
$rotas->post("/api/pedidos/painel/etiqueta/rastreio", "Controller\ControllerEntrega", "consultarRastreio")->admin()->permissao(Model\ModelUsuario::AREA_PEDIDOS);
$rotas->get("/api/pedidos/rastreio", "Controller\ControllerEntrega", "rastreio")->cliente();
$rotas->post("/api/webhook/melhorenvio", "Controller\ControllerEntrega", "receberWebhookMelhorEnvio")->semCsrf();

// Devolução por arrependimento: o cliente solicita (recibo com protocolo) e o painel conduz (receber, avaliar os itens, recusar)
$rotas->post("/api/pedidos/painel/receber-devolucao", "Controller\ControllerPedido", "receberDevolucao")->admin()->permissao(Model\ModelUsuario::AREA_PEDIDOS);
$rotas->post("/api/pedidos/painel/avaliar-devolucao", "Controller\ControllerPedido", "avaliarDevolucao")->admin()->permissao(Model\ModelUsuario::AREA_PEDIDOS);
$rotas->post("/api/pedidos/painel/recusar-devolucao", "Controller\ControllerPedido", "recusarDevolucao")->admin()->permissao(Model\ModelUsuario::AREA_PEDIDOS);

// Devolução e troca por item (E45): o cliente pede (multipart, com até 3 fotos na pasta privada), o painel estorna só os itens aceitos
// ou cria o pedido de troca; a foto sai só pela rota que confere o dono ou o administrador. Para desligar, tire estas rotas.
$rotas->post("/api/pedidos/solicitacao", "Controller\ControllerPedido", "solicitar")->cliente()->funcionalidade("trocas");
$rotas->post("/api/pedidos/painel/estornar-devolucao", "Controller\ControllerPedido", "estornarDevolucaoItens")->admin()->permissao(Model\ModelUsuario::AREA_PEDIDOS);
$rotas->post("/api/pedidos/painel/trocar-devolucao", "Controller\ControllerPedido", "trocarDevolucao")->admin()->permissao(Model\ModelUsuario::AREA_PEDIDOS);
$rotas->get("/api/devolucoes/foto", "Controller\ControllerFoto", "exibir");

// E54 (avaliações dos produtos; funcionalidade isolada: para desligar, tire este bloco, o bloco "E54" do ControllerHome/ControllerPedido/ControllerCliente e os blocos "E54" dos templates)
// Público: avaliações aprovadas do produto e a foto de avaliação (aprovada = pública; pendente só o autor ou o administrador). Cliente: avalia o item entregue.
// Painel (área "avaliacoes"): moderação e resposta pública.
$rotas->get("/api/avaliacoes", "Controller\ControllerAvaliacao", "listar")->funcionalidade("avaliacoes");
$rotas->get("/api/avaliacoes/foto", "Controller\ControllerFoto", "exibirAvaliacao")->funcionalidade("avaliacoes");
$rotas->post("/api/avaliacoes/salvar", "Controller\ControllerAvaliacao", "salvar")->cliente()->funcionalidade("avaliacoes");
$rotas->get("/api/avaliacoes/todas", "Controller\ControllerAvaliacao", "todas")->admin()->permissao(Model\ModelUsuario::AREA_AVALIACOES)->funcionalidade("avaliacoes");
$rotas->get("/api/avaliacoes/detalhe", "Controller\ControllerAvaliacao", "detalhe")->admin()->permissao(Model\ModelUsuario::AREA_AVALIACOES)->funcionalidade("avaliacoes");
$rotas->post("/api/avaliacoes/moderar", "Controller\ControllerAvaliacao", "moderar")->admin()->permissao(Model\ModelUsuario::AREA_AVALIACOES)->funcionalidade("avaliacoes");
$rotas->post("/api/avaliacoes/responder", "Controller\ControllerAvaliacao", "responder")->admin()->permissao(Model\ModelUsuario::AREA_AVALIACOES)->funcionalidade("avaliacoes");

// E58 (atendimento do cliente: chamados com protocolo e prazo de resposta; funcionalidade isolada: para desligar, tire este bloco)
$rotas->view("/conta/atendimento", "view/view_pedidos.php")->cliente()->funcionalidade("atendimento");
$rotas->post("/api/chamados/abrir", "Controller\ControllerChamado", "abrir")->cliente()->funcionalidade("atendimento");
$rotas->get("/api/chamados", "Controller\ControllerChamado", "listar")->cliente()->funcionalidade("atendimento");
$rotas->get("/api/chamados/detalhe", "Controller\ControllerChamado", "detalhe")->cliente()->funcionalidade("atendimento");
$rotas->post("/api/chamados/responder", "Controller\ControllerChamado", "responder")->cliente()->funcionalidade("atendimento");
$rotas->post("/api/chamados/encerrar", "Controller\ControllerChamado", "encerrar")->cliente()->funcionalidade("atendimento");
// Painel (área "atendimento"): fila, resposta da loja, encerramento e alerta da Visão geral.
$rotas->get("/api/chamados/painel", "Controller\ControllerChamado", "listarPainel")->admin()->permissao(Model\ModelUsuario::AREA_ATENDIMENTO)->funcionalidade("atendimento");
$rotas->get("/api/chamados/painel/detalhe", "Controller\ControllerChamado", "detalharPainel")->admin()->permissao(Model\ModelUsuario::AREA_ATENDIMENTO)->funcionalidade("atendimento");
$rotas->post("/api/chamados/painel/responder", "Controller\ControllerChamado", "responderPainel")->admin()->permissao(Model\ModelUsuario::AREA_ATENDIMENTO)->funcionalidade("atendimento");
$rotas->post("/api/chamados/painel/encerrar", "Controller\ControllerChamado", "encerrarPainel")->admin()->permissao(Model\ModelUsuario::AREA_ATENDIMENTO)->funcionalidade("atendimento");
$rotas->get("/api/painel/atendimento", "Controller\ControllerChamado", "alertasPainel")->admin()->permissao(Model\ModelUsuario::AREA_ATENDIMENTO)->funcionalidade("atendimento");

// E58 (dúvidas sobre o produto; funcionalidade isolada: para desligar, tire este bloco, o bloco "E58" do ControllerCliente/ModelExportacao e o bloco "E58" da página do produto)
// Público: dúvidas publicadas do produto. Cliente: pergunta e vê as próprias dúvidas do produto. A moderação do painel está nas rotas abaixo.
$rotas->get("/api/duvidas", "Controller\ControllerDuvida", "listar")->funcionalidade("duvidas");
$rotas->post("/api/duvidas/perguntar", "Controller\ControllerDuvida", "perguntar")->cliente()->funcionalidade("duvidas");
$rotas->get("/api/duvidas/minhas", "Controller\ControllerDuvida", "minhas")->cliente()->funcionalidade("duvidas");
// Painel (área "atendimento"): lista paginada, detalhe, resposta (publica) e recusa.
$rotas->get("/api/duvidas/painel", "Controller\ControllerDuvida", "listarPainel")->admin()->permissao(Model\ModelUsuario::AREA_ATENDIMENTO)->funcionalidade("duvidas");
$rotas->get("/api/duvidas/painel/detalhe", "Controller\ControllerDuvida", "detalharPainel")->admin()->permissao(Model\ModelUsuario::AREA_ATENDIMENTO)->funcionalidade("duvidas");
$rotas->post("/api/duvidas/painel/responder", "Controller\ControllerDuvida", "responderPainel")->admin()->permissao(Model\ModelUsuario::AREA_ATENDIMENTO)->funcionalidade("duvidas");
$rotas->post("/api/duvidas/painel/recusar", "Controller\ControllerDuvida", "recusarPainel")->admin()->permissao(Model\ModelUsuario::AREA_ATENDIMENTO)->funcionalidade("duvidas");

// Pagamento: meios disponíveis no checkout (público, só id, tipo e nome); contas bancárias e meios só no painel
$rotas->get("/api/recebimentos", "Controller\ControllerRecebimento", "disponiveis");
$rotas->get("/api/recebimentos/todos", "Controller\ControllerRecebimento", "listar")->admin()->permissao(Model\ModelUsuario::AREA_PAGAMENTOS);
// Histórico de transações do PIX automático (E24): lista paginada, só leitura
$rotas->get("/api/pagamentos", "Controller\ControllerRecebimento", "historico")->admin()->permissao(Model\ModelUsuario::AREA_PAGAMENTOS);
$rotas->post("/api/recebimentos/salvar", "Controller\ControllerRecebimento", "salvar")->admin()->permissao(Model\ModelUsuario::AREA_PAGAMENTOS);
$rotas->post("/api/recebimentos/remover", "Controller\ControllerRecebimento", "remover")->admin()->permissao(Model\ModelUsuario::AREA_PAGAMENTOS);
$rotas->get("/api/contas", "Controller\ControllerConta", "listar")->admin()->permissao(Model\ModelUsuario::AREA_PAGAMENTOS);
$rotas->post("/api/contas/salvar", "Controller\ControllerConta", "salvar")->admin()->permissao(Model\ModelUsuario::AREA_PAGAMENTOS);
$rotas->post("/api/contas/remover", "Controller\ControllerConta", "remover")->admin()->permissao(Model\ModelUsuario::AREA_PAGAMENTOS);

// E-mails dos pedidos: lista (padrão: pendentes e com falha) e reenvio, só no painel
$rotas->get("/api/notificacoes", "Controller\ControllerNotificacao", "listar")->admin()->permissao(Model\ModelUsuario::AREA_EMAILS);
$rotas->post("/api/notificacoes/reenviar", "Controller\ControllerNotificacao", "reenviar")->admin()->permissao(Model\ModelUsuario::AREA_EMAILS);

// Clientes no painel (só administrador): lista paginada com os agregados dos pedidos, detalhe (grava a consulta na auditoria) e reenvio da confirmação do e-mail
$rotas->get("/api/clientes/painel", "Controller\ControllerCliente", "listarPainel")->admin()->permissao(Model\ModelUsuario::AREA_CLIENTES)->funcionalidade("clientes");
$rotas->get("/api/clientes/painel/detalhe", "Controller\ControllerCliente", "detalharPainel")->admin()->permissao(Model\ModelUsuario::AREA_CLIENTES)->funcionalidade("clientes");
$rotas->post("/api/clientes/painel/reenviar", "Controller\ControllerCliente", "reenviarPainel")->admin()->permissao(Model\ModelUsuario::AREA_CLIENTES)->funcionalidade("clientes");

// Auditoria do painel (só leitura, só administrador): lista paginada com filtros, detalhe com antes e depois e autores do filtro
$rotas->get("/api/auditoria", "Controller\ControllerAuditoria", "listar")->admin()->permissao(Model\ModelUsuario::AREA_AUDITORIA);
$rotas->get("/api/auditoria/detalhe", "Controller\ControllerAuditoria", "detalhe")->admin()->permissao(Model\ModelUsuario::AREA_AUDITORIA);
$rotas->get("/api/auditoria/autores", "Controller\ControllerAuditoria", "autores")->admin()->permissao(Model\ModelUsuario::AREA_AUDITORIA);

// Relatórios (E48, E49: clientes, devoluções, segmentos e comparativo; só o Dono: mostram faturamento, custo e margem); para desligar, tire estas rotas, a área AREA_RELATORIOS e o item do menu.
$rotas->get("/api/relatorios/vendas", "Controller\ControllerRelatorio", "vendas")->admin()->permissao(Model\ModelUsuario::AREA_RELATORIOS)->funcionalidade("relatorios");
$rotas->get("/api/relatorios/mais-vendidos", "Controller\ControllerRelatorio", "maisVendidos")->admin()->permissao(Model\ModelUsuario::AREA_RELATORIOS)->funcionalidade("relatorios");
$rotas->get("/api/relatorios/estoque", "Controller\ControllerRelatorio", "estoque")->admin()->permissao(Model\ModelUsuario::AREA_RELATORIOS)->funcionalidade("relatorios");
$rotas->get("/api/relatorios/financeiro", "Controller\ControllerRelatorio", "financeiro")->admin()->permissao(Model\ModelUsuario::AREA_RELATORIOS)->funcionalidade("relatorios");
$rotas->get("/api/relatorios/clientes", "Controller\ControllerRelatorio", "clientes")->admin()->permissao(Model\ModelUsuario::AREA_RELATORIOS)->funcionalidade("relatorios");
$rotas->get("/api/relatorios/devolucoes", "Controller\ControllerRelatorio", "devolucoes")->admin()->permissao(Model\ModelUsuario::AREA_RELATORIOS)->funcionalidade("relatorios");
$rotas->get("/api/relatorios/segmentos", "Controller\ControllerRelatorio", "segmentos")->admin()->permissao(Model\ModelUsuario::AREA_RELATORIOS)->funcionalidade("relatorios");
$rotas->get("/api/relatorios/comparativo", "Controller\ControllerRelatorio", "comparativo")->admin()->permissao(Model\ModelUsuario::AREA_RELATORIOS)->funcionalidade("relatorios");
$rotas->get("/api/relatorios/csv", "Controller\ControllerRelatorio", "csv")->admin()->permissao(Model\ModelUsuario::AREA_RELATORIOS)->funcionalidade("relatorios");

// Incidentes de segurança (LGPD): lista paginada e cadastro/edição, sem exclusão, só o Dono
$rotas->get("/api/incidentes", "Controller\ControllerIncidente", "listar")->admin()->permissao(Model\ModelUsuario::AREA_INCIDENTES)->funcionalidade("incidentes");
$rotas->post("/api/incidentes/salvar", "Controller\ControllerIncidente", "salvar")->admin()->permissao(Model\ModelUsuario::AREA_INCIDENTES)->funcionalidade("incidentes");

// Funcionalidades liga/desliga (F03, só o Dono). Rota de funcionalidade opcional leva ->funcionalidade("<chave>"): desligada, responde 404.
$rotas->get("/api/funcionalidades", "Controller\ControllerFuncionalidade", "listar")->admin()->permissao(Model\ModelUsuario::AREA_FUNCIONALIDADES);
$rotas->post("/api/funcionalidades/salvar", "Controller\ControllerFuncionalidade", "salvar")->admin()->permissao(Model\ModelUsuario::AREA_FUNCIONALIDADES);

// Banner da vitrine: leitura pública, edição só do administrador
$rotas->get("/api/banner", "Controller\ControllerBanner", "obter");
$rotas->post("/api/banner/salvar", "Controller\ControllerBanner", "salvar")->admin()->permissao(Model\ModelUsuario::AREA_VISUAL);

// Dados da loja (nome, localização, logo, cor principal, filtros, redes sociais, dados legais, card e modal do produto): leitura pública, edição só do administrador
$rotas->get("/api/loja", "Controller\ControllerLoja", "obter");
$rotas->get("/api/loja/completa", "Controller\ControllerLoja", "obterCompleta")->admin()->permissao(Model\ModelUsuario::AREA_VISUAL);
$rotas->post("/api/loja/paginas", "Controller\ControllerLoja", "salvarPaginas")->admin()->permissao(Model\ModelUsuario::AREA_PAGINAS)->funcionalidade("paginas");
$rotas->post("/api/loja/salvar", "Controller\ControllerLoja", "salvar")->admin()->permissao(Model\ModelUsuario::AREA_VISUAL);
$rotas->post("/api/loja/filtros", "Controller\ControllerLoja", "salvarFiltros")->admin()->permissao(Model\ModelUsuario::AREA_VISUAL);
$rotas->post("/api/loja/redes", "Controller\ControllerLoja", "salvarRedes")->admin()->permissao(Model\ModelUsuario::AREA_VISUAL);
$rotas->post("/api/loja/legais", "Controller\ControllerLoja", "salvarLegais")->admin()->permissao(Model\ModelUsuario::AREA_VISUAL);
$rotas->post("/api/loja/card", "Controller\ControllerLoja", "salvarCard")->admin()->permissao(Model\ModelUsuario::AREA_VISUAL);
$rotas->post("/api/loja/modal", "Controller\ControllerLoja", "salvarModal")->admin()->permissao(Model\ModelUsuario::AREA_VISUAL);

// Páginas institucionais (termos, privacidade, trocas, entrega e contato): leitura pública por slug da lista fixa, edição do texto só do administrador
$rotas->get("/api/paginas", "Controller\ControllerPagina", "obter")->funcionalidade("paginas");
$rotas->get("/api/paginas/todas", "Controller\ControllerPagina", "listar")->admin()->permissao(Model\ModelUsuario::AREA_PAGINAS)->funcionalidade("paginas");
$rotas->post("/api/paginas/salvar", "Controller\ControllerPagina", "salvar")->admin()->permissao(Model\ModelUsuario::AREA_PAGINAS)->funcionalidade("paginas");
$rotas->post("/api/paginas/ativar", "Controller\ControllerPagina", "ativar")->admin()->permissao(Model\ModelUsuario::AREA_PAGINAS)->funcionalidade("paginas");

// Perguntas frequentes (E43): leitura pública das ativas; lista do painel, cadastro, exclusão e ordem só do Dono (mesma área das Páginas)
$rotas->get("/api/perguntas", "Controller\ControllerPergunta", "listar")->funcionalidade("perguntas");
$rotas->get("/api/perguntas/todas", "Controller\ControllerPergunta", "todas")->admin()->permissao(Model\ModelUsuario::AREA_PAGINAS)->funcionalidade("perguntas");
$rotas->post("/api/perguntas/salvar", "Controller\ControllerPergunta", "salvar")->admin()->permissao(Model\ModelUsuario::AREA_PAGINAS)->funcionalidade("perguntas");
$rotas->post("/api/perguntas/remover", "Controller\ControllerPergunta", "remover")->admin()->permissao(Model\ModelUsuario::AREA_PAGINAS)->funcionalidade("perguntas");
$rotas->post("/api/perguntas/ordem", "Controller\ControllerPergunta", "ordem")->admin()->permissao(Model\ModelUsuario::AREA_PAGINAS)->funcionalidade("perguntas");

// Home configurável (E42): leitura pública das seções ativas com os produtos; lista do painel, cadastro, exclusão e ordem só do Dono (área do Personalizar site). Para desligar a funcionalidade, tire estas rotas.
$rotas->get("/api/secoes", "Controller\ControllerSecao", "listar")->funcionalidade("home");
$rotas->get("/api/secoes/todas", "Controller\ControllerSecao", "todas")->admin()->permissao(Model\ModelUsuario::AREA_VISUAL)->funcionalidade("home");
$rotas->post("/api/secoes/salvar", "Controller\ControllerSecao", "salvar")->admin()->permissao(Model\ModelUsuario::AREA_VISUAL)->funcionalidade("home");
$rotas->post("/api/secoes/remover", "Controller\ControllerSecao", "remover")->admin()->permissao(Model\ModelUsuario::AREA_VISUAL)->funcionalidade("home");
$rotas->post("/api/secoes/ordem", "Controller\ControllerSecao", "ordem")->admin()->permissao(Model\ModelUsuario::AREA_VISUAL)->funcionalidade("home");

// Opções: leitura pública (filtros da vitrine), escrita só do administrador
$rotas->get("/api/tamanhos", "Controller\ControllerTamanho", "listar");
$rotas->post("/api/tamanhos/salvar", "Controller\ControllerTamanho", "salvar")->admin()->permissao(Model\ModelUsuario::AREA_ATRIBUTOS);
$rotas->post("/api/tamanhos/remover", "Controller\ControllerTamanho", "remover")->admin()->permissao(Model\ModelUsuario::AREA_ATRIBUTOS);

$rotas->get("/api/cores", "Controller\ControllerCor", "listar");
$rotas->post("/api/cores/salvar", "Controller\ControllerCor", "salvar")->admin()->permissao(Model\ModelUsuario::AREA_ATRIBUTOS);
$rotas->post("/api/cores/remover", "Controller\ControllerCor", "remover")->admin()->permissao(Model\ModelUsuario::AREA_ATRIBUTOS);

$rotas->get("/api/modelagens", "Controller\ControllerModelagem", "listar");
$rotas->post("/api/modelagens/salvar", "Controller\ControllerModelagem", "salvar")->admin()->permissao(Model\ModelUsuario::AREA_ATRIBUTOS);
$rotas->post("/api/modelagens/remover", "Controller\ControllerModelagem", "remover")->admin()->permissao(Model\ModelUsuario::AREA_ATRIBUTOS);

$rotas->get("/api/categorias", "Controller\ControllerCategoria", "listar")->funcionalidade("categorias");
$rotas->get("/api/categorias/todas", "Controller\ControllerCategoria", "todas")->admin()->permissao(Model\ModelUsuario::AREA_ATRIBUTOS)->funcionalidade("categorias");
$rotas->post("/api/categorias/salvar", "Controller\ControllerCategoria", "salvar")->admin()->permissao(Model\ModelUsuario::AREA_ATRIBUTOS)->funcionalidade("categorias");
$rotas->post("/api/categorias/remover", "Controller\ControllerCategoria", "remover")->admin()->permissao(Model\ModelUsuario::AREA_ATRIBUTOS)->funcionalidade("categorias");

// Painel: produtos, estoque e visão geral
$rotas->get("/api/produtos", "Controller\ControllerProduto", "listar")->admin()->permissao(Model\ModelUsuario::AREA_PRODUTOS);
$rotas->post("/api/produtos/cadastrar", "Controller\ControllerProduto", "cadastrar")->admin()->permissao(Model\ModelUsuario::AREA_PRODUTOS);
$rotas->post("/api/produtos/alterar", "Controller\ControllerProduto", "alterar")->admin()->permissao(Model\ModelUsuario::AREA_PRODUTOS);
$rotas->post("/api/produtos/remover", "Controller\ControllerProduto", "remover")->admin()->permissao(Model\ModelUsuario::AREA_PRODUTOS);

$rotas->get("/api/estoque", "Controller\ControllerEstoque", "listar")->admin()->permissao(Model\ModelUsuario::AREA_ESTOQUE);
$rotas->post("/api/estoque/movimentar", "Controller\ControllerEstoque", "movimentar")->admin()->permissao(Model\ModelUsuario::AREA_ESTOQUE);
$rotas->post("/api/estoque/remover", "Controller\ControllerEstoque", "remover")->admin()->permissao(Model\ModelUsuario::AREA_ESTOQUE);

$rotas->get("/api/painel/resumo", "Controller\ControllerDashboard", "resumo")->admin()->permissao(Model\ModelUsuario::AREA_DASHBOARD);
$rotas->get("/api/painel/alertas", "Controller\ControllerDashboard", "alertas")->admin()->permissao(Model\ModelUsuario::AREA_DASHBOARD);
$rotas->get("/api/painel/pedidos-parados", "Controller\ControllerDashboard", "pedidosParados")->admin()->permissao(Model\ModelUsuario::AREA_DASHBOARD);
$rotas->get("/api/painel/estornos", "Controller\ControllerDashboard", "estornosPendentes")->admin()->permissao(Model\ModelUsuario::AREA_DASHBOARD);
$rotas->get("/api/painel/recentes", "Controller\ControllerDashboard", "recentes")->admin()->permissao(Model\ModelUsuario::AREA_DASHBOARD);

// Usuários: lista, cadastro, papel e situação são só do Dono; os demais administradores mexem só na própria conta
$rotas->get("/api/usuarios", "Controller\ControllerUsuario", "listar")->admin()->permissao(Model\ModelUsuario::AREA_USUARIOS);
$rotas->get("/api/usuarios/atual", "Controller\ControllerUsuario", "atual")->admin()->permissao(Model\ModelUsuario::AREA_CONTA);
$rotas->post("/api/usuarios/cadastrar", "Controller\ControllerUsuario", "cadastrar")->admin()->permissao(Model\ModelUsuario::AREA_USUARIOS);
$rotas->post("/api/usuarios/ativar", "Controller\ControllerUsuario", "ativar")->admin()->permissao(Model\ModelUsuario::AREA_USUARIOS);
$rotas->post("/api/usuarios/papel", "Controller\ControllerUsuario", "papel")->admin()->permissao(Model\ModelUsuario::AREA_USUARIOS);
$rotas->post("/api/usuarios/alterar-nome", "Controller\ControllerUsuario", "alterarNome")->admin()->permissao(Model\ModelUsuario::AREA_CONTA);
$rotas->post("/api/usuarios/alterar-senha", "Controller\ControllerUsuario", "alterarSenha")->admin()->permissao(Model\ModelUsuario::AREA_CONTA);
$rotas->post("/api/usuarios/duas-etapas/iniciar", "Controller\ControllerUsuario", "iniciarDuasEtapas")->admin()->permissao(Model\ModelUsuario::AREA_CONTA);
$rotas->post("/api/usuarios/duas-etapas/ativar", "Controller\ControllerUsuario", "ativarDuasEtapas")->admin()->permissao(Model\ModelUsuario::AREA_CONTA);
$rotas->post("/api/usuarios/duas-etapas/codigos", "Controller\ControllerUsuario", "gerarCodigos")->admin()->permissao(Model\ModelUsuario::AREA_CONTA);
$rotas->post("/api/usuarios/duas-etapas/desativar", "Controller\ControllerUsuario", "desativarDuasEtapas")->admin()->permissao(Model\ModelUsuario::AREA_CONTA);

$rotas->fallback("view/view_404.php");

$rotas->process();
