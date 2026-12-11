<?php /* Carrega a loja e os slugs das páginas visíveis; mais abaixo a página desativada responde 404. */ ?>
<?php $persistenciaLoja = new \Persistencia\PersistenciaLoja(); $loja = $persistenciaLoja->getPublicaOuPadrao(); $persistenciaPagina = new \Persistencia\PersistenciaPagina(); $slugsPaginas = $persistenciaPagina->getSlugsAtivos(); if ($slugsPaginas === null) { $slugsPaginas = []; } ?>
<?php
// Página desativada (ou liga/desliga geral desligado): a tela responde a página não encontrada.
$requisicaoPagina = new \Utils\HttpRequest();
// Perguntas frequentes (E43): a tela só existe com pergunta ativa (e as páginas da loja ligadas).
$caminhoPagina = ltrim($requisicaoPagina->getCaminho(), "/");
$perguntasAtivas = [];
if ($caminhoPagina === "perguntas") {
    $persistenciaPergunta = new \Persistencia\PersistenciaPergunta();
    $perguntasAtivas = $persistenciaPergunta->getAtivas();
    if ($perguntasAtivas === null) {
        $perguntasAtivas = [];
    }
}
if (!in_array($caminhoPagina, $slugsPaginas, true) && !($caminhoPagina === "perguntas" && count($perguntasAtivas) > 0)) {
    http_response_code(404);
    include DIR_ROOT . "/view/view_404.php";
    return;
}
?>
<!doctype html>
<html lang="pt-BR" ng-app="luci.app.paginas" ng-csp="no-unsafe-eval">
<head ng-non-bindable>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="loja" data-nome="<?php echo htmlspecialchars($loja->getNome(), ENT_QUOTES, "UTF-8"); ?>" data-sigla="<?php echo htmlspecialchars($loja->getSigla(), ENT_QUOTES, "UTF-8"); ?>" data-logo="<?php echo htmlspecialchars((string) $loja->getUrlLogo(), ENT_QUOTES, "UTF-8"); ?>" data-texto-rodape="<?php echo htmlspecialchars((string) $loja->getTextoRodape(), ENT_QUOTES, "UTF-8"); ?>" data-filtros="<?php echo htmlspecialchars($loja->getFiltrosVisiveis(), ENT_QUOTES, "UTF-8"); ?>" data-funcionalidades="<?php $persistenciaFuncionalidade = new \Persistencia\PersistenciaFuncionalidade(); echo htmlspecialchars(implode(",", $persistenciaFuncionalidade->getChavesAtivas()), ENT_QUOTES, "UTF-8"); ?>" data-whatsapp="<?php echo htmlspecialchars((string) $loja->getWhatsapp(), ENT_QUOTES, "UTF-8"); ?>" data-instagram="<?php echo htmlspecialchars((string) $loja->getInstagram(), ENT_QUOTES, "UTF-8"); ?>" data-razao-social="<?php echo htmlspecialchars((string) $loja->getRazaoSocial(), ENT_QUOTES, "UTF-8"); ?>" data-documento="<?php echo htmlspecialchars((string) $loja->getDocumentoFormatado(), ENT_QUOTES, "UTF-8"); ?>" data-endereco="<?php echo htmlspecialchars((string) $loja->getEnderecoLegal(), ENT_QUOTES, "UTF-8"); ?>" data-email-contato="<?php echo htmlspecialchars((string) $loja->getEmailContato(), ENT_QUOTES, "UTF-8"); ?>" data-telefone-contato="<?php echo htmlspecialchars((string) $loja->getTelefoneContatoFormatado(), ENT_QUOTES, "UTF-8"); ?>" data-paginas="<?php echo htmlspecialchars(implode(",", $slugsPaginas), ENT_QUOTES, "UTF-8"); ?>" data-card="<?php echo htmlspecialchars($loja->getCardVisivel(), ENT_QUOTES, "UTF-8"); ?>" data-card-texto-oferta="<?php echo htmlspecialchars((string) $loja->getCardTextoOferta(), ENT_QUOTES, "UTF-8"); ?>" data-card-posicao-oferta="<?php echo htmlspecialchars($loja->getPosicaoOfertaSegura(), ENT_QUOTES, "UTF-8"); ?>" data-mensagem-flutuante="<?php echo htmlspecialchars($loja->getMensagemFlutuante(), ENT_QUOTES, "UTF-8"); ?>">
  <?php
  $seo = new \Utils\Seo();
  $seo->setNomeSite($loja->getNome())->setCaminho("/" . $caminhoPagina)->setImagem($loja->getUrlLogo());
  if ($caminhoPagina === "perguntas") {
      $seo->setTitulo("Perguntas frequentes · " . $loja->getNome())->setDescricao("Respostas às dúvidas mais comuns sobre a loja, os pedidos e a entrega.");
      // FAQPage isolado: para desligar as perguntas, basta tirar esta linha
      $seo->adicionarJsonLd(\Utils\Seo::jsonLdPerguntas($perguntasAtivas));
  } else {
      $persistenciaTituloPagina = new \Persistencia\PersistenciaPagina();
      $paginaAtual = $persistenciaTituloPagina->getBySlug($caminhoPagina);
      $tituloPagina = "Informações da loja";
      if ($paginaAtual !== null) {
          $tituloPagina = $paginaAtual->getTitulo();
      }
      $seo->setTitulo($tituloPagina . " · " . $loja->getNome())->setDescricao("Termos de uso, política de privacidade, trocas e devoluções, entrega e contato da loja.");
  }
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
  <link rel="stylesheet" href="/public/components/footer/footer.css">
  <link rel="stylesheet" href="/public/components/toast/toast.css">
  <link rel="stylesheet" href="/public/components/paginas/paginas.css">
</head>
<body>

  <app-paginas></app-paginas>

  <script src="/public/lib/angular.min.js"></script>
  <script src="/public/lib/bootstrap.bundle.min.js"></script>

  <script src="/public/core/core.module.js"></script>
  <script src="/public/core/csrf.service.js"></script>
  <script src="/public/core/api.service.js"></script>
  <script src="/public/services/carrinho.service.js"></script>
  <script src="/public/services/cliente.service.js"></script>
  <script src="/public/services/pagina.service.js"></script>
  <script src="/public/services/pedido.service.js"></script>

  <script src="/public/components/campo-csrf/campo-csrf.js"></script>
  <script src="/public/components/navbar/navbar.js"></script>
  <script src="/public/components/footer/footer.js"></script>
  <script src="/public/components/toast/toast.js"></script>
  <script src="/public/components/paginas/paginas.js"></script>

  <script src="/public/app/paginas.app.js"></script>
</body>
</html>
