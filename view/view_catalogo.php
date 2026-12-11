<?php /* Carrega a loja (já filtrada pelo que está oculto) e os slugs das páginas visíveis; o bloco SEO monta title, canonical, Open Graph e JSON-LD. */ ?>
<?php $persistenciaLoja = new \Persistencia\PersistenciaLoja(); $loja = $persistenciaLoja->getPublicaOuPadrao(); $persistenciaPagina = new \Persistencia\PersistenciaPagina(); $slugsPaginas = $persistenciaPagina->getSlugsAtivos(); if ($slugsPaginas === null) { $slugsPaginas = []; } ?>
<!doctype html>
<html lang="pt-BR" ng-app="luci.app.catalogo" ng-csp="no-unsafe-eval">
<head ng-non-bindable>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="loja" data-nome="<?php echo htmlspecialchars($loja->getNome(), ENT_QUOTES, "UTF-8"); ?>" data-sigla="<?php echo htmlspecialchars($loja->getSigla(), ENT_QUOTES, "UTF-8"); ?>" data-logo="<?php echo htmlspecialchars((string) $loja->getUrlLogo(), ENT_QUOTES, "UTF-8"); ?>" data-texto-rodape="<?php echo htmlspecialchars((string) $loja->getTextoRodape(), ENT_QUOTES, "UTF-8"); ?>" data-filtros="<?php echo htmlspecialchars($loja->getFiltrosVisiveis(), ENT_QUOTES, "UTF-8"); ?>" data-funcionalidades="<?php $persistenciaFuncionalidade = new \Persistencia\PersistenciaFuncionalidade(); echo htmlspecialchars(implode(",", $persistenciaFuncionalidade->getChavesAtivas()), ENT_QUOTES, "UTF-8"); ?>" data-whatsapp="<?php echo htmlspecialchars((string) $loja->getWhatsapp(), ENT_QUOTES, "UTF-8"); ?>" data-instagram="<?php echo htmlspecialchars((string) $loja->getInstagram(), ENT_QUOTES, "UTF-8"); ?>" data-razao-social="<?php echo htmlspecialchars((string) $loja->getRazaoSocial(), ENT_QUOTES, "UTF-8"); ?>" data-documento="<?php echo htmlspecialchars((string) $loja->getDocumentoFormatado(), ENT_QUOTES, "UTF-8"); ?>" data-endereco="<?php echo htmlspecialchars((string) $loja->getEnderecoLegal(), ENT_QUOTES, "UTF-8"); ?>" data-email-contato="<?php echo htmlspecialchars((string) $loja->getEmailContato(), ENT_QUOTES, "UTF-8"); ?>" data-telefone-contato="<?php echo htmlspecialchars((string) $loja->getTelefoneContatoFormatado(), ENT_QUOTES, "UTF-8"); ?>" data-paginas="<?php echo htmlspecialchars(implode(",", $slugsPaginas), ENT_QUOTES, "UTF-8"); ?>" data-card="<?php echo htmlspecialchars($loja->getCardVisivel(), ENT_QUOTES, "UTF-8"); ?>" data-card-texto-oferta="<?php echo htmlspecialchars((string) $loja->getCardTextoOferta(), ENT_QUOTES, "UTF-8"); ?>" data-card-posicao-oferta="<?php echo htmlspecialchars($loja->getPosicaoOfertaSegura(), ENT_QUOTES, "UTF-8"); ?>" data-mensagem-flutuante="<?php echo htmlspecialchars($loja->getMensagemFlutuante(), ENT_QUOTES, "UTF-8"); ?>">
  <?php
  $seo = new \Utils\Seo();
  $seo->setTitulo($loja->getNome())->setDescricao("Catálogo de camisetas com modelos, cores e tamanhos disponíveis.")->setCaminho("/")->setNomeSite($loja->getNome())->setImagem($loja->getUrlLogo())->adicionarJsonLd(\Utils\Seo::jsonLdLoja($loja));
  echo $seo->renderizar();
  ?>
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
  <link rel="stylesheet" href="/public/components/hero/hero.css">
  <link rel="stylesheet" href="/public/components/filtros/filtros.css">
  <link rel="stylesheet" href="/public/components/favorito/favorito.css">
  <link rel="stylesheet" href="/public/components/produto-card/produto-card.css">
  <link rel="stylesheet" href="/public/components/vitrine-secao/vitrine-secao.css">
  <link rel="stylesheet" href="/public/components/estado-vazio/estado-vazio.css">
  <link rel="stylesheet" href="/public/components/paginacao/paginacao.css">
  <link rel="stylesheet" href="/public/components/footer/footer.css">
  <link rel="stylesheet" href="/public/components/whatsapp-float/whatsapp-float.css">
  <link rel="stylesheet" href="/public/components/toast/toast.css">
  <link rel="stylesheet" href="/public/components/catalogo/catalogo.css">
</head>
<body>

  <app-catalogo></app-catalogo>

  <script src="/public/lib/angular.min.js"></script>
  <script src="/public/lib/bootstrap.bundle.min.js"></script>

  <script src="/public/core/core.module.js"></script>
  <script src="/public/core/csrf.service.js"></script>
  <script src="/public/core/api.service.js"></script>
  <script src="/public/services/catalogo.service.js"></script>
  <script src="/public/services/favorito.service.js"></script>
  <script src="/public/services/carrinho.service.js"></script>
  <script src="/public/services/cliente.service.js"></script>
  <script src="/public/services/pagina.service.js"></script>
  <script src="/public/services/banner.service.js"></script>
  <script src="/public/services/loja.service.js"></script>

  <script src="/public/components/campo-csrf/campo-csrf.js"></script>
  <script src="/public/components/navbar/navbar.js"></script>
  <script src="/public/components/hero/hero.js"></script>
  <script src="/public/components/filtros/filtros.js"></script>
  <script src="/public/components/favorito/favorito.js"></script>
  <script src="/public/components/produto-card/produto-card.js"></script>
  <script src="/public/components/vitrine-secao/vitrine-secao.js"></script>
  <script src="/public/components/estado-vazio/estado-vazio.js"></script>
  <script src="/public/components/paginacao/paginacao.js"></script>
  <script src="/public/components/footer/footer.js"></script>
  <script src="/public/components/whatsapp-float/whatsapp-float.js"></script>
  <script src="/public/components/toast/toast.js"></script>
  <script src="/public/components/catalogo/catalogo.js"></script>

  <script src="/public/app/catalogo.app.js"></script>
</body>
</html>
