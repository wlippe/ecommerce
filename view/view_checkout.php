<?php /* Carrega a loja e os slugs das páginas visíveis; com o cartão disponível, troca a CSP desta resposta pela do Mercado Pago antes de qualquer saída (E25). */ ?>
<?php $persistenciaLoja = new \Persistencia\PersistenciaLoja(); $loja = $persistenciaLoja->getPublicaOuPadrao(); $persistenciaPagina = new \Persistencia\PersistenciaPagina(); $slugsPaginas = $persistenciaPagina->getSlugsAtivos(); if ($slugsPaginas === null) { $slugsPaginas = []; } $persistenciaRecebimento = new \Persistencia\PersistenciaRecebimento(); $cartao = $persistenciaRecebimento->getCartaoDisponivel(); if ($cartao !== null) { \Utils\Ambiente::liberarMercadoPago(); } ?>
<!doctype html>
<html lang="pt-BR" ng-app="luci.app.checkout" ng-csp="no-unsafe-eval">
<head ng-non-bindable>
  <meta charset="utf-8">
  <meta name="robots" content="noindex, nofollow">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="loja" data-nome="<?php echo htmlspecialchars($loja->getNome(), ENT_QUOTES, "UTF-8"); ?>" data-sigla="<?php echo htmlspecialchars($loja->getSigla(), ENT_QUOTES, "UTF-8"); ?>" data-logo="<?php echo htmlspecialchars((string) $loja->getUrlLogo(), ENT_QUOTES, "UTF-8"); ?>" data-texto-rodape="<?php echo htmlspecialchars((string) $loja->getTextoRodape(), ENT_QUOTES, "UTF-8"); ?>" data-filtros="<?php echo htmlspecialchars($loja->getFiltrosVisiveis(), ENT_QUOTES, "UTF-8"); ?>" data-funcionalidades="<?php $persistenciaFuncionalidade = new \Persistencia\PersistenciaFuncionalidade(); echo htmlspecialchars(implode(",", $persistenciaFuncionalidade->getChavesAtivas()), ENT_QUOTES, "UTF-8"); ?>" data-whatsapp="<?php echo htmlspecialchars((string) $loja->getWhatsapp(), ENT_QUOTES, "UTF-8"); ?>" data-instagram="<?php echo htmlspecialchars((string) $loja->getInstagram(), ENT_QUOTES, "UTF-8"); ?>" data-razao-social="<?php echo htmlspecialchars((string) $loja->getRazaoSocial(), ENT_QUOTES, "UTF-8"); ?>" data-documento="<?php echo htmlspecialchars((string) $loja->getDocumentoFormatado(), ENT_QUOTES, "UTF-8"); ?>" data-endereco="<?php echo htmlspecialchars((string) $loja->getEnderecoLegal(), ENT_QUOTES, "UTF-8"); ?>" data-email-contato="<?php echo htmlspecialchars((string) $loja->getEmailContato(), ENT_QUOTES, "UTF-8"); ?>" data-telefone-contato="<?php echo htmlspecialchars((string) $loja->getTelefoneContatoFormatado(), ENT_QUOTES, "UTF-8"); ?>" data-paginas="<?php echo htmlspecialchars(implode(",", $slugsPaginas), ENT_QUOTES, "UTF-8"); ?>" data-card="<?php echo htmlspecialchars($loja->getCardVisivel(), ENT_QUOTES, "UTF-8"); ?>" data-card-texto-oferta="<?php echo htmlspecialchars((string) $loja->getCardTextoOferta(), ENT_QUOTES, "UTF-8"); ?>" data-card-posicao-oferta="<?php echo htmlspecialchars($loja->getPosicaoOfertaSegura(), ENT_QUOTES, "UTF-8"); ?>" data-mensagem-flutuante="<?php echo htmlspecialchars($loja->getMensagemFlutuante(), ENT_QUOTES, "UTF-8"); ?>">
  <meta name="description" content="Finalizar compra: dados, entrega, pagamento e revisão do pedido.">
  <?php if ($cartao !== null) { ?><meta name="mercado-pago" data-chave-publica="<?php echo htmlspecialchars(\Utils\MercadoPago::getChavePublica(), ENT_QUOTES, "UTF-8"); ?>"><?php } ?>
  <title>Finalizar compra · <?php echo htmlspecialchars($loja->getNome(), ENT_QUOTES, "UTF-8"); ?></title>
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
  <link rel="stylesheet" href="/public/components/checkout-dados/checkout-dados.css">
  <link rel="stylesheet" href="/public/components/checkout-entrega/checkout-entrega.css">
  <link rel="stylesheet" href="/public/components/checkout-pagamento/checkout-pagamento.css">
  <link rel="stylesheet" href="/public/components/checkout-revisao/checkout-revisao.css">
  <link rel="stylesheet" href="/public/components/checkout/checkout.css">
</head>
<body>

  <app-checkout></app-checkout>

  <?php if ($cartao !== null) { ?><!-- Cartão (E25): SDK do Mercado Pago só nesta tela e só com o cartão ativo (exceção à regra "sem CDN"). -->
  <script src="https://sdk.mercadopago.com/js/v2"></script><?php } ?>
  <script src="/public/lib/angular.min.js"></script>
  <script src="/public/lib/bootstrap.bundle.min.js"></script>

  <script src="/public/core/core.module.js"></script>
  <script src="/public/core/csrf.service.js"></script>
  <script src="/public/core/api.service.js"></script>
  <script src="/public/services/carrinho.service.js"></script>
  <script src="/public/services/cliente.service.js"></script>
  <script src="/public/services/pagina.service.js"></script>
  <script src="/public/services/frete.service.js"></script>
  <script src="/public/services/pagamento.service.js"></script>
  <script src="/public/services/pedido.service.js"></script>

  <script src="/public/components/campo-csrf/campo-csrf.js"></script>
  <script src="/public/components/navbar/navbar.js"></script>
  <script src="/public/components/footer/footer.js"></script>
  <script src="/public/components/toast/toast.js"></script>
  <script src="/public/components/checkout-dados/checkout-dados.js"></script>
  <script src="/public/components/checkout-entrega/checkout-entrega.js"></script>
  <script src="/public/components/checkout-pagamento/checkout-pagamento.js"></script>
  <script src="/public/components/checkout-revisao/checkout-revisao.js"></script>
  <script src="/public/components/checkout/checkout.js"></script>

  <script src="/public/app/checkout.app.js"></script>
</body>
</html>
