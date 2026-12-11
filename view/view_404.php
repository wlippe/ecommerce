<?php /* Tela 404: dados básicos da loja para a identidade visual (sem aviso de páginas). */ ?>
<?php $persistenciaLoja = new \Persistencia\PersistenciaLoja(); $loja = $persistenciaLoja->getAtualOuPadrao(); ?>
<!doctype html>
<html lang="pt-BR" ng-app="luci.app.erro" ng-csp="no-unsafe-eval">
<head ng-non-bindable>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="loja" data-nome="<?php echo htmlspecialchars($loja->getNome(), ENT_QUOTES, "UTF-8"); ?>" data-sigla="<?php echo htmlspecialchars($loja->getSigla(), ENT_QUOTES, "UTF-8"); ?>" data-logo="<?php echo htmlspecialchars((string) $loja->getUrlLogo(), ENT_QUOTES, "UTF-8"); ?>" data-texto-rodape="<?php echo htmlspecialchars((string) $loja->getTextoRodape(), ENT_QUOTES, "UTF-8"); ?>" data-filtros="<?php echo htmlspecialchars($loja->getFiltrosVisiveis(), ENT_QUOTES, "UTF-8"); ?>" data-funcionalidades="<?php $persistenciaFuncionalidade = new \Persistencia\PersistenciaFuncionalidade(); echo htmlspecialchars(implode(",", $persistenciaFuncionalidade->getChavesAtivas()), ENT_QUOTES, "UTF-8"); ?>">
  <meta name="robots" content="noindex">
  <title>Página não encontrada · <?php echo htmlspecialchars($loja->getNome(), ENT_QUOTES, "UTF-8"); ?></title>
  <link rel="icon" href="<?php echo htmlspecialchars($loja->getUrlFavicon(), ENT_QUOTES, "UTF-8"); ?>">

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <?php if ($loja->getUrlFonte() !== null) { ?><link href="<?php echo htmlspecialchars($loja->getUrlFonte(), ENT_QUOTES, "UTF-8"); ?>" rel="stylesheet"><?php } ?>

  <link rel="stylesheet" href="/public/styles/base.css">
  <style><?php echo $loja->getCss(); ?></style>
  <link rel="stylesheet" href="/public/components/erro-pagina/erro-pagina.css">
</head>
<body>

  <app-erro-pagina
      codigo="404" titulo="Página não encontrada" link-texto="Voltar ao catálogo" link-href="/"
      mensagem="O endereço que você acessou não existe ou foi movido.">
  </app-erro-pagina>

  <script src="/public/lib/angular.min.js"></script>
  <script src="/public/core/core.module.js"></script>
  <script src="/public/components/erro-pagina/erro-pagina.js"></script>
  <script src="/public/app/erro.app.js"></script>

</body>
</html>
