<?php /* Carrega a loja (já filtrada pelo que está oculto) e os slugs das páginas visíveis para o <head> e o rodapé. */ ?>
<?php $persistenciaLoja = new \Persistencia\PersistenciaLoja(); $loja = $persistenciaLoja->getPublicaOuPadrao(); $persistenciaPagina = new \Persistencia\PersistenciaPagina(); $slugsPaginas = $persistenciaPagina->getSlugsAtivos(); if ($slugsPaginas === null) { $slugsPaginas = []; } ?>
<!doctype html>
<html lang="pt-BR" ng-app="luci.app.pedidos" ng-csp="no-unsafe-eval">
<head ng-non-bindable>
  <meta charset="utf-8">
  <meta name="robots" content="noindex, nofollow">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="loja" data-nome="<?php echo htmlspecialchars($loja->getNome(), ENT_QUOTES, "UTF-8"); ?>" data-sigla="<?php echo htmlspecialchars($loja->getSigla(), ENT_QUOTES, "UTF-8"); ?>" data-logo="<?php echo htmlspecialchars((string) $loja->getUrlLogo(), ENT_QUOTES, "UTF-8"); ?>" data-texto-rodape="<?php echo htmlspecialchars((string) $loja->getTextoRodape(), ENT_QUOTES, "UTF-8"); ?>" data-filtros="<?php echo htmlspecialchars($loja->getFiltrosVisiveis(), ENT_QUOTES, "UTF-8"); ?>" data-funcionalidades="<?php $persistenciaFuncionalidade = new \Persistencia\PersistenciaFuncionalidade(); echo htmlspecialchars(implode(",", $persistenciaFuncionalidade->getChavesAtivas()), ENT_QUOTES, "UTF-8"); ?>" data-whatsapp="<?php echo htmlspecialchars((string) $loja->getWhatsapp(), ENT_QUOTES, "UTF-8"); ?>" data-instagram="<?php echo htmlspecialchars((string) $loja->getInstagram(), ENT_QUOTES, "UTF-8"); ?>" data-razao-social="<?php echo htmlspecialchars((string) $loja->getRazaoSocial(), ENT_QUOTES, "UTF-8"); ?>" data-documento="<?php echo htmlspecialchars((string) $loja->getDocumentoFormatado(), ENT_QUOTES, "UTF-8"); ?>" data-endereco="<?php echo htmlspecialchars((string) $loja->getEnderecoLegal(), ENT_QUOTES, "UTF-8"); ?>" data-email-contato="<?php echo htmlspecialchars((string) $loja->getEmailContato(), ENT_QUOTES, "UTF-8"); ?>" data-telefone-contato="<?php echo htmlspecialchars((string) $loja->getTelefoneContatoFormatado(), ENT_QUOTES, "UTF-8"); ?>" data-paginas="<?php echo htmlspecialchars(implode(",", $slugsPaginas), ENT_QUOTES, "UTF-8"); ?>" data-card="<?php echo htmlspecialchars($loja->getCardVisivel(), ENT_QUOTES, "UTF-8"); ?>" data-card-texto-oferta="<?php echo htmlspecialchars((string) $loja->getCardTextoOferta(), ENT_QUOTES, "UTF-8"); ?>" data-card-posicao-oferta="<?php echo htmlspecialchars($loja->getPosicaoOfertaSegura(), ENT_QUOTES, "UTF-8"); ?>" data-mensagem-flutuante="<?php echo htmlspecialchars($loja->getMensagemFlutuante(), ENT_QUOTES, "UTF-8"); ?>">
  <meta name="description" content="Meus pedidos: situação, itens, entrega e instruções de pagamento.">
  <title>Meus pedidos · <?php echo htmlspecialchars($loja->getNome(), ENT_QUOTES, "UTF-8"); ?></title>
  <link rel="icon" href="<?php echo htmlspecialchars($loja->getUrlFavicon(), ENT_QUOTES, "UTF-8"); ?>">

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <?php if ($loja->getUrlFonte() !== null) { ?><link href="<?php echo htmlspecialchars($loja->getUrlFonte(), ENT_QUOTES, "UTF-8"); ?>" rel="stylesheet"><?php } ?>
  <link rel="stylesheet" href="/public/lib/bootstrap.min.css">
  <link rel="stylesheet" href="/public/lib/bootstrap-icons.min.css">

  <link rel="stylesheet" href="/public/styles/base.css">
  <style><?php echo $loja->getCss(); ?></style>
  <link rel="stylesheet" href="/public/components/navbar/navbar.css">
  <link rel="stylesheet" href="/public/components/campo-csrf/campo-csrf.css">
  <link rel="stylesheet" href="/public/components/footer/footer.css">
  <link rel="stylesheet" href="/public/components/toast/toast.css">
  <link rel="stylesheet" href="/public/components/status/status.css">
  <link rel="stylesheet" href="/public/components/modal/modal.css">
  <link rel="stylesheet" href="/public/components/modal-arrependimento/modal-arrependimento.css">
  <link rel="stylesheet" href="/public/components/modal-avaliacao/modal-avaliacao.css">
  <link rel="stylesheet" href="/public/components/pedido-lista/pedido-lista.css">
  <link rel="stylesheet" href="/public/components/qr-codigo/qr-codigo.css">
  <link rel="stylesheet" href="/public/components/pedido-detalhe/pedido-detalhe.css">
  <link rel="stylesheet" href="/public/components/modal-confirm/modal-confirm.css">
  <link rel="stylesheet" href="/public/components/modal-endereco/modal-endereco.css">
  <link rel="stylesheet" href="/public/components/conta-enderecos/conta-enderecos.css">
  <link rel="stylesheet" href="/public/components/minha-conta/minha-conta.css">
  <link rel="stylesheet" href="/public/components/favorito/favorito.css">
  <link rel="stylesheet" href="/public/components/favoritos/favoritos.css">
  <link rel="stylesheet" href="/public/components/modal-chamado/modal-chamado.css">
  <link rel="stylesheet" href="/public/components/atendimento/atendimento.css">
  <link rel="stylesheet" href="/public/components/pedidos/pedidos.css">
</head>
<body>

  <app-pedidos></app-pedidos>

  <script src="/public/lib/angular.min.js"></script>
  <script src="/public/lib/bootstrap.bundle.min.js"></script>
  <script src="/public/lib/qrcode.min.js"></script>

  <script src="/public/core/core.module.js"></script>
  <script src="/public/core/csrf.service.js"></script>
  <script src="/public/core/api.service.js"></script>
  <script src="/public/services/carrinho.service.js"></script>
  <script src="/public/services/catalogo.service.js"></script>
  <script src="/public/services/cliente.service.js"></script>
  <script src="/public/services/pagina.service.js"></script>
  <script src="/public/services/frete.service.js"></script>
  <script src="/public/services/pagamento.service.js"></script>
  <script src="/public/services/pedido.service.js"></script>
  <script src="/public/services/favorito.service.js"></script>
  <script src="/public/services/avaliacao.service.js"></script>

  <script src="/public/components/campo-csrf/campo-csrf.js"></script>
  <script src="/public/components/navbar/navbar.js"></script>
  <script src="/public/components/footer/footer.js"></script>
  <script src="/public/components/toast/toast.js"></script>
  <script src="/public/components/status/status.js"></script>
  <script src="/public/components/modal/modal.js"></script>
  <script src="/public/components/modal-arrependimento/modal-arrependimento.js"></script>
  <script src="/public/components/modal-avaliacao/modal-avaliacao.js"></script>
  <script src="/public/components/pedido-lista/pedido-lista.js"></script>
  <script src="/public/components/qr-codigo/qr-codigo.js"></script>
  <script src="/public/components/pedido-detalhe/pedido-detalhe.js"></script>
  <script src="/public/components/modal-confirm/modal-confirm.js"></script>
  <script src="/public/components/modal-endereco/modal-endereco.js"></script>
  <script src="/public/components/conta-enderecos/conta-enderecos.js"></script>
  <script src="/public/components/minha-conta/minha-conta.js"></script>
  <script src="/public/components/favorito/favorito.js"></script>
  <script src="/public/components/favoritos/favoritos.js"></script>
  <script src="/public/components/modal-chamado/modal-chamado.js"></script>
  <script src="/public/components/atendimento/atendimento.js"></script>
  <script src="/public/components/pedidos/pedidos.js"></script>

  <script src="/public/app/pedidos.app.js"></script>
</body>
</html>
