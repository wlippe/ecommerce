<?php /* Telas de login do painel: carrega a loja completa para a identidade visual. */ ?>
<?php $persistenciaLoja = new \Persistencia\PersistenciaLoja(); $loja = $persistenciaLoja->getAtualOuPadrao(); ?>
<!doctype html>
<html lang="pt-BR" ng-app="luci.app.login" ng-csp="no-unsafe-eval">
<head ng-non-bindable>
  <meta charset="utf-8">
  <meta name="robots" content="noindex, nofollow">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="loja" data-nome="<?php echo htmlspecialchars($loja->getNome(), ENT_QUOTES, "UTF-8"); ?>" data-sigla="<?php echo htmlspecialchars($loja->getSigla(), ENT_QUOTES, "UTF-8"); ?>" data-logo="<?php echo htmlspecialchars((string) $loja->getUrlLogo(), ENT_QUOTES, "UTF-8"); ?>" data-texto-rodape="<?php echo htmlspecialchars((string) $loja->getTextoRodape(), ENT_QUOTES, "UTF-8"); ?>" data-filtros="<?php echo htmlspecialchars($loja->getFiltrosVisiveis(), ENT_QUOTES, "UTF-8"); ?>" data-funcionalidades="<?php $persistenciaFuncionalidade = new \Persistencia\PersistenciaFuncionalidade(); echo htmlspecialchars(implode(",", $persistenciaFuncionalidade->getChavesAtivas()), ENT_QUOTES, "UTF-8"); ?>">
  <meta name="description" content="Acesso administrativo ao catálogo de camisetas.">
  <title>Entrar · <?php echo htmlspecialchars($loja->getNome(), ENT_QUOTES, "UTF-8"); ?></title>
  <link rel="icon" href="<?php echo htmlspecialchars($loja->getUrlFavicon(), ENT_QUOTES, "UTF-8"); ?>">

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <?php if ($loja->getUrlFonte() !== null) { ?><link href="<?php echo htmlspecialchars($loja->getUrlFonte(), ENT_QUOTES, "UTF-8"); ?>" rel="stylesheet"><?php } ?>
  <link rel="stylesheet" href="/public/lib/bootstrap.min.css">
  <link rel="stylesheet" href="/public/lib/bootstrap-icons.min.css">

  <link rel="stylesheet" href="/public/styles/base.css">
  <style><?php echo $loja->getCss(); ?></style>
  <link rel="stylesheet" href="/public/components/navbar/navbar.css">
  <link rel="stylesheet" href="/public/components/footer/footer.css">
  <link rel="stylesheet" href="/public/components/campo-csrf/campo-csrf.css">
  <link rel="stylesheet" href="/public/components/login-intro/login-intro.css">
  <link rel="stylesheet" href="/public/components/login-form/login-form.css">
  <link rel="stylesheet" href="/public/components/login-codigo/login-codigo.css">
  <link rel="stylesheet" href="/public/components/recuperar-senha/recuperar-senha.css">
  <link rel="stylesheet" href="/public/components/redefinir-senha/redefinir-senha.css">
  <link rel="stylesheet" href="/public/components/toast/toast.css">
  <link rel="stylesheet" href="/public/components/login/login.css">
</head>
<body>

  <app-login></app-login>

  <script src="/public/lib/angular.min.js"></script>
  <script src="/public/lib/bootstrap.bundle.min.js"></script>

  <script src="/public/core/core.module.js"></script>
  <script src="/public/core/csrf.service.js"></script>
  <script src="/public/core/api.service.js"></script>
  <script src="/public/services/pagina.service.js"></script>
  <script src="/public/services/cliente.service.js"></script>

  <script src="/public/components/navbar/navbar.js"></script>
  <script src="/public/components/footer/footer.js"></script>

  <script src="/public/components/campo-csrf/campo-csrf.js"></script>
  <script src="/public/components/login-intro/login-intro.js"></script>
  <script src="/public/components/login-form/login-form.js"></script>
  <script src="/public/components/login-codigo/login-codigo.js"></script>
  <script src="/public/components/recuperar-senha/recuperar-senha.js"></script>
  <script src="/public/components/redefinir-senha/redefinir-senha.js"></script>
  <script src="/public/components/toast/toast.js"></script>
  <script src="/public/components/login/login.js"></script>

  <script src="/public/app/login.app.js"></script>
</body>
</html>
