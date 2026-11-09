<?php $persistenciaLoja = new \Persistencia\PersistenciaLoja(); $loja = $persistenciaLoja->getAtualOuPadrao(); $lojaPublica = $persistenciaLoja->getPublicaOuPadrao(); ?>
<!doctype html>
<html lang="pt-BR" ng-app="luci.app.painel" ng-csp="no-unsafe-eval">
<head ng-non-bindable>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="loja" data-nome="<?php echo htmlspecialchars($loja->getNome(), ENT_QUOTES, "UTF-8"); ?>" data-sigla="<?php echo htmlspecialchars($loja->getSigla(), ENT_QUOTES, "UTF-8"); ?>" data-logo="<?php echo htmlspecialchars((string) $loja->getUrlLogo(), ENT_QUOTES, "UTF-8"); ?>" data-texto-rodape="<?php echo htmlspecialchars((string) $loja->getTextoRodape(), ENT_QUOTES, "UTF-8"); ?>" data-filtros="<?php echo htmlspecialchars($loja->getFiltrosVisiveis(), ENT_QUOTES, "UTF-8"); ?>"
        data-razao-social="<?php echo htmlspecialchars((string) $lojaPublica->getRazaoSocial(), ENT_QUOTES, "UTF-8"); ?>"
        data-documento="<?php echo htmlspecialchars((string) $lojaPublica->getDocumentoFormatado(), ENT_QUOTES, "UTF-8"); ?>"
        data-endereco="<?php echo htmlspecialchars((string) $lojaPublica->getEnderecoLegal(), ENT_QUOTES, "UTF-8"); ?>"
        data-email-contato="<?php echo htmlspecialchars((string) $lojaPublica->getEmailContato(), ENT_QUOTES, "UTF-8"); ?>"
        data-telefone-contato="<?php echo htmlspecialchars((string) $lojaPublica->getTelefoneContatoFormatado(), ENT_QUOTES, "UTF-8"); ?>">
  <title>Painel administrativo | <?php echo htmlspecialchars($loja->getNome(), ENT_QUOTES, "UTF-8"); ?></title>
  <link rel="icon" href="<?php echo htmlspecialchars($loja->getUrlFavicon(), ENT_QUOTES, "UTF-8"); ?>">

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <?php if ($loja->getUrlFonte() !== null) { ?><link href="<?php echo htmlspecialchars($loja->getUrlFonte(), ENT_QUOTES, "UTF-8"); ?>" rel="stylesheet"><?php } ?>
  <link rel="stylesheet" href="/public/lib/bootstrap.min.css">
  <link rel="stylesheet" href="/public/lib/bootstrap-icons.min.css">

  <link rel="stylesheet" href="/public/styles/base.css">
  <style><?php echo $loja->getCss(); ?></style>
  <link rel="stylesheet" href="/public/styles/painel.css">

  <link rel="stylesheet" href="/public/components/footer/footer.css">

  <link rel="stylesheet" href="/public/components/modal/modal.css">
  <link rel="stylesheet" href="/public/components/toast/toast.css">
  <link rel="stylesheet" href="/public/components/status/status.css">
  <link rel="stylesheet" href="/public/components/card-estatistica/card-estatistica.css">
  <link rel="stylesheet" href="/public/components/card-painel/card-painel.css">
  <link rel="stylesheet" href="/public/components/cabecalho-pagina/cabecalho-pagina.css">
  <link rel="stylesheet" href="/public/components/filtro-tabela/filtro-tabela.css">
  <link rel="stylesheet" href="/public/components/produto-celula/produto-celula.css">
  <link rel="stylesheet" href="/public/components/acao-rapida/acao-rapida.css">
  <link rel="stylesheet" href="/public/components/alerta-estoque/alerta-estoque.css">
  <link rel="stylesheet" href="/public/components/alertas-pedidos/alertas-pedidos.css">
  <link rel="stylesheet" href="/public/components/pilula/pilula.css">
  <link rel="stylesheet" href="/public/components/paginacao/paginacao.css">

  <link rel="stylesheet" href="/public/components/painel-sidebar/painel-sidebar.css">
  <link rel="stylesheet" href="/public/components/painel-topbar/painel-topbar.css">
  <link rel="stylesheet" href="/public/components/secao-dashboard/secao-dashboard.css">
  <link rel="stylesheet" href="/public/components/secao-produtos/secao-produtos.css">
  <link rel="stylesheet" href="/public/components/secao-estoque/secao-estoque.css">
  <link rel="stylesheet" href="/public/components/secao-atributos/secao-atributos.css">
  <link rel="stylesheet" href="/public/components/secao-transportadoras/secao-transportadoras.css">
  <link rel="stylesheet" href="/public/components/secao-pagamentos/secao-pagamentos.css">
  <link rel="stylesheet" href="/public/components/secao-pedidos/secao-pedidos.css">
  <link rel="stylesheet" href="/public/components/secao-notificacoes/secao-notificacoes.css">
  <link rel="stylesheet" href="/public/components/modal-auditoria/modal-auditoria.css">
  <link rel="stylesheet" href="/public/components/secao-auditoria/secao-auditoria.css">
  <link rel="stylesheet" href="/public/components/modal-pagina/modal-pagina.css">
  <link rel="stylesheet" href="/public/components/secao-paginas/secao-paginas.css">
  <link rel="stylesheet" href="/public/components/modal-pedido/modal-pedido.css">
  <link rel="stylesheet" href="/public/components/hero/hero.css">
  <link rel="stylesheet" href="/public/components/filtros/filtros.css">
  <link rel="stylesheet" href="/public/components/secao-visual/secao-visual.css">
  <link rel="stylesheet" href="/public/components/produto-card/produto-card.css">
  <link rel="stylesheet" href="/public/components/produto-modal/produto-modal.css">
  <link rel="stylesheet" href="/public/components/qr-codigo/qr-codigo.css">
  <link rel="stylesheet" href="/public/components/secao-conta/secao-conta.css">

  <link rel="stylesheet" href="/public/components/galeria-upload/galeria-upload.css">
  <link rel="stylesheet" href="/public/components/modal-produto/modal-produto.css">
  <link rel="stylesheet" href="/public/components/modal-estoque/modal-estoque.css">
  <link rel="stylesheet" href="/public/components/modal-confirm/modal-confirm.css">
  <link rel="stylesheet" href="/public/components/modal-atributos/modal-atributos.css">

  <link rel="stylesheet" href="/public/components/painel/painel.css">
</head>
<body>

  <app-painel></app-painel>

  <script src="/public/lib/angular.min.js"></script>
  <script src="/public/lib/bootstrap.bundle.min.js"></script>
  <script src="/public/lib/qrcode.min.js"></script>

  <script src="/public/core/core.module.js"></script>
  <script src="/public/core/csrf.service.js"></script>
  <script src="/public/core/api.service.js"></script>
  <script src="/public/services/estoque.service.js"></script>
  <script src="/public/services/produto.service.js"></script>
  <script src="/public/services/atributo.service.js"></script>
  <script src="/public/services/painel.service.js"></script>
  <script src="/public/services/banner.service.js"></script>
  <script src="/public/services/loja.service.js"></script>
  <script src="/public/services/catalogo.service.js"></script>
  <script src="/public/services/frete.service.js"></script>
  <script src="/public/services/pagamento.service.js"></script>
  <script src="/public/services/notificacao.service.js"></script>
  <script src="/public/services/auditoria.service.js"></script>
  <script src="/public/services/pedido.service.js"></script>
  <script src="/public/services/pagina.service.js"></script>

  <script src="/public/components/footer/footer.js"></script>

  <script src="/public/components/modal/modal.js"></script>
  <script src="/public/components/toast/toast.js"></script>
  <script src="/public/components/status/status.js"></script>
  <script src="/public/components/card-estatistica/card-estatistica.js"></script>
  <script src="/public/components/card-painel/card-painel.js"></script>
  <script src="/public/components/cabecalho-pagina/cabecalho-pagina.js"></script>
  <script src="/public/components/filtro-tabela/filtro-tabela.js"></script>
  <script src="/public/components/produto-celula/produto-celula.js"></script>
  <script src="/public/components/acao-rapida/acao-rapida.js"></script>
  <script src="/public/components/alerta-estoque/alerta-estoque.js"></script>
  <script src="/public/components/alertas-pedidos/alertas-pedidos.js"></script>
  <script src="/public/components/pilula/pilula.js"></script>
  <script src="/public/components/paginacao/paginacao.js"></script>

  <script src="/public/components/painel-sidebar/painel-sidebar.js"></script>
  <script src="/public/components/painel-topbar/painel-topbar.js"></script>
  <script src="/public/components/secao-dashboard/secao-dashboard.js"></script>
  <script src="/public/components/secao-produtos/secao-produtos.js"></script>
  <script src="/public/components/secao-estoque/secao-estoque.js"></script>
  <script src="/public/components/secao-atributos/secao-atributos.js"></script>
  <script src="/public/components/secao-transportadoras/secao-transportadoras.js"></script>
  <script src="/public/components/secao-pagamentos/secao-pagamentos.js"></script>
  <script src="/public/components/modal-pedido/modal-pedido.js"></script>
  <script src="/public/components/secao-pedidos/secao-pedidos.js"></script>
  <script src="/public/components/secao-notificacoes/secao-notificacoes.js"></script>
  <script src="/public/components/modal-auditoria/modal-auditoria.js"></script>
  <script src="/public/components/secao-auditoria/secao-auditoria.js"></script>
  <script src="/public/components/modal-pagina/modal-pagina.js"></script>
  <script src="/public/components/secao-paginas/secao-paginas.js"></script>
  <script src="/public/components/filtros/filtros.js"></script>
  <script src="/public/components/produto-card/produto-card.js"></script>
  <script src="/public/components/produto-modal/produto-modal.js"></script>
  <script src="/public/components/secao-visual/secao-visual.js"></script>
  <script src="/public/components/qr-codigo/qr-codigo.js"></script>
  <script src="/public/components/secao-conta/secao-conta.js"></script>

  <script src="/public/components/galeria-upload/galeria-upload.js"></script>
  <script src="/public/components/modal-produto/modal-produto.js"></script>
  <script src="/public/components/modal-estoque/modal-estoque.js"></script>
  <script src="/public/components/modal-confirm/modal-confirm.js"></script>
  <script src="/public/components/modal-atributos/modal-atributos.js"></script>

  <script src="/public/components/painel/painel.js"></script>
  <script src="/public/app/painel.app.js"></script>
</body>
</html>
