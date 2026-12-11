<?php
// Página do produto (/produto/<slug>-<id>): o id é o número depois do último hífen; só produto publicado, com o slug certo.
$requisicao = new \Utils\HttpRequest();
$caminho = $requisicao->getCaminho();
$idProduto = 0;
if (preg_match("/^\/produto\/(?:[^\/]*-)?(\d{1,9})$/", $caminho, $partes) === 1) {
    $idProduto = (int) $partes[1];
}
$persistenciaProduto = new \Persistencia\PersistenciaProduto();
$produto = null;
if ($idProduto > 0) {
    $produto = $persistenciaProduto->getPublicadoPorId($idProduto);
    if ($produto === null && $persistenciaProduto->isErro()) {
        \Utils\TratamentoErro::responderErro(\Utils\HttpStatus::INTERNAL_SERVER_ERROR);
        return;
    }
}
if ($produto === null) {
    http_response_code(\Utils\HttpStatus::NOT_FOUND);
    include DIR_ROOT . "/view/view_404.php";
    return;
}
if ($caminho !== $produto->getCaminho()) {
    header("Location: " . $produto->getCaminho(), true, 301);
    return;
}
$produtos = $persistenciaProduto->carregarRelacionamentos([$produto]);
if ($produtos === null) {
    \Utils\TratamentoErro::responderErro(\Utils\HttpStatus::INTERNAL_SERVER_ERROR);
    return;
}
// E54: média, total e as últimas avaliações aprovadas (JSON-LD e bloco para quem não roda JS); falha só tira o bloco, a página abre.
$persistenciaAvaliacao = new \Persistencia\PersistenciaAvaliacao();
$avaliacoesRecentes = [];
if ($persistenciaAvaliacao->carregarResumo($produtos) !== null && (int) $produtos[0]->getAvaliacaoTotal() > 0) {
    $recentes = $persistenciaAvaliacao->getRecentesPublicas($produtos[0]->getId(), \Model\ModelAvaliacao::MAXIMO_JSON_LD);
    if ($recentes !== null) {
        $avaliacoesRecentes = $recentes;
    }
}
$persistenciaLoja = new \Persistencia\PersistenciaLoja();
$loja = $persistenciaLoja->getPublicaOuPadrao();
$persistenciaPagina = new \Persistencia\PersistenciaPagina();
$slugsPaginas = $persistenciaPagina->getSlugsAtivos();
if ($slugsPaginas === null) {
    $slugsPaginas = [];
}
$descricao = trim((string) $produto->getDescricao());
$resumo = trim(preg_replace("/\s+/u", " ", $descricao));
if ($resumo === "") {
    $resumo = "Camiseta " . $produto->getNome() . " na " . $loja->getNome() . ".";
}
$resumo = mb_substr($resumo, 0, 160, "UTF-8");
$precoPromocional = null;
if ($produto->isPromocao()) {
    $precoPromocional = "R$ " . number_format((float) $produto->getPrecoPromocional(), 2, ",", ".");
}
$precoNormal = "R$ " . number_format((float) $produto->getPreco(), 2, ",", ".");
// Parcelamento (E25): o meio de cartão ativo (com o Mercado Pago configurado) dá as parcelas máximas e o valor mínimo da parcela.
$persistenciaRecebimento = new \Persistencia\PersistenciaRecebimento();
$cartao = $persistenciaRecebimento->getCartaoDisponivel();
?>
<!doctype html>
<html lang="pt-BR" ng-app="luci.app.produto" ng-csp="no-unsafe-eval">
<head ng-non-bindable>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?php if ($cartao !== null) { ?><meta name="parcelamento" data-parcelas="<?php echo (int) $cartao->getParcelas(); ?>" data-minima="<?php echo htmlspecialchars(\Utils\Dinheiro::paraTexto($cartao->getParcelaMinimaCentavos()), ENT_QUOTES, "UTF-8"); ?>"><?php } ?>
  <meta name="loja" data-nome="<?php echo htmlspecialchars($loja->getNome(), ENT_QUOTES, "UTF-8"); ?>" data-sigla="<?php echo htmlspecialchars($loja->getSigla(), ENT_QUOTES, "UTF-8"); ?>" data-logo="<?php echo htmlspecialchars((string) $loja->getUrlLogo(), ENT_QUOTES, "UTF-8"); ?>" data-texto-rodape="<?php echo htmlspecialchars((string) $loja->getTextoRodape(), ENT_QUOTES, "UTF-8"); ?>" data-filtros="<?php echo htmlspecialchars($loja->getFiltrosVisiveis(), ENT_QUOTES, "UTF-8"); ?>" data-funcionalidades="<?php $persistenciaFuncionalidade = new \Persistencia\PersistenciaFuncionalidade(); echo htmlspecialchars(implode(",", $persistenciaFuncionalidade->getChavesAtivas()), ENT_QUOTES, "UTF-8"); ?>" data-whatsapp="<?php echo htmlspecialchars((string) $loja->getWhatsapp(), ENT_QUOTES, "UTF-8"); ?>" data-instagram="<?php echo htmlspecialchars((string) $loja->getInstagram(), ENT_QUOTES, "UTF-8"); ?>" data-razao-social="<?php echo htmlspecialchars((string) $loja->getRazaoSocial(), ENT_QUOTES, "UTF-8"); ?>" data-documento="<?php echo htmlspecialchars((string) $loja->getDocumentoFormatado(), ENT_QUOTES, "UTF-8"); ?>" data-endereco="<?php echo htmlspecialchars((string) $loja->getEnderecoLegal(), ENT_QUOTES, "UTF-8"); ?>" data-email-contato="<?php echo htmlspecialchars((string) $loja->getEmailContato(), ENT_QUOTES, "UTF-8"); ?>" data-telefone-contato="<?php echo htmlspecialchars((string) $loja->getTelefoneContatoFormatado(), ENT_QUOTES, "UTF-8"); ?>" data-paginas="<?php echo htmlspecialchars(implode(",", $slugsPaginas), ENT_QUOTES, "UTF-8"); ?>" data-card="<?php echo htmlspecialchars($loja->getCardVisivel(), ENT_QUOTES, "UTF-8"); ?>" data-card-texto-oferta="<?php echo htmlspecialchars((string) $loja->getCardTextoOferta(), ENT_QUOTES, "UTF-8"); ?>" data-card-posicao-oferta="<?php echo htmlspecialchars($loja->getPosicaoOfertaSegura(), ENT_QUOTES, "UTF-8"); ?>" data-mensagem-flutuante="<?php echo htmlspecialchars($loja->getMensagemFlutuante(), ENT_QUOTES, "UTF-8"); ?>">
  <?php
  $seo = new \Utils\Seo();
  $seo->setTitulo($produto->getNome() . " · " . $loja->getNome())->setDescricao($resumo)->setCaminho($produto->getCaminho())->setTipo("product")->setNomeSite($loja->getNome());
  if ($produto->getUrlCapa() !== null) {
      $seo->setImagem($produto->getUrlCapa());
  } else {
      $seo->setImagem($loja->getUrlLogo());
  }
  $seo->adicionarJsonLd(\Utils\Seo::jsonLdProduto($produtos[0], $loja, $resumo, $avaliacoesRecentes));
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
  <link rel="stylesheet" href="/public/components/whatsapp-float/whatsapp-float.css">
  <link rel="stylesheet" href="/public/components/toast/toast.css">
  <link rel="stylesheet" href="/public/components/modal/modal.css">
  <link rel="stylesheet" href="/public/components/favorito/favorito.css">
  <link rel="stylesheet" href="/public/components/produto-card/produto-card.css">
  <link rel="stylesheet" href="/public/components/produto-pagina/produto-pagina.css">
</head>
<body>

  <app-produto-pagina id-produto="<?php echo (int) $produto->getId(); ?>">
    <main class="container py-4" ng-non-bindable>
      <h1><?php echo htmlspecialchars($produto->getNome(), ENT_QUOTES, "UTF-8"); ?></h1>
      <p>
        <?php if ($precoPromocional !== null) { ?><s><?php echo htmlspecialchars($precoNormal, ENT_QUOTES, "UTF-8"); ?></s> <strong><?php echo htmlspecialchars($precoPromocional, ENT_QUOTES, "UTF-8"); ?></strong><?php } else { ?><strong><?php echo htmlspecialchars($precoNormal, ENT_QUOTES, "UTF-8"); ?></strong><?php } ?>
      </p>
      <?php /* E54: avaliações aprovadas (texto puro, escapado) para quem não roda JS e para o SEO */ if (!empty($avaliacoesRecentes)) { ?>
      <p>Avaliação <?php echo htmlspecialchars(number_format((float) $produtos[0]->getAvaliacaoMedia(), 1, ",", ""), ENT_QUOTES, "UTF-8"); ?> de 5 (<?php echo (int) $produtos[0]->getAvaliacaoTotal(); ?>)</p>
      <?php foreach ($avaliacoesRecentes as $avaliacao) { ?>
      <blockquote><?php echo (int) $avaliacao->getNota(); ?>/5 · <?php echo htmlspecialchars($avaliacao->getAutor(), ENT_QUOTES, "UTF-8"); ?><br><?php echo nl2br(htmlspecialchars((string) $avaliacao->getComentario(), ENT_QUOTES, "UTF-8")); ?></blockquote>
      <?php } } ?>
      <?php if ($descricao !== "") { ?><p><?php echo nl2br(htmlspecialchars($descricao, ENT_QUOTES, "UTF-8")); ?></p><?php } ?>
      <?php foreach ($produto->getImagens() as $imagem) { ?>
      <img src="<?php echo htmlspecialchars($imagem->getUrl(), ENT_QUOTES, "UTF-8"); ?>" alt="<?php echo htmlspecialchars($produto->getNome(), ENT_QUOTES, "UTF-8"); ?>" width="400" loading="lazy">
      <?php } ?>
      <p><a href="/">Voltar ao catálogo</a></p>
    </main>
  </app-produto-pagina>

  <script src="/public/lib/angular.min.js"></script>
  <script src="/public/lib/bootstrap.bundle.min.js"></script>

  <script src="/public/core/core.module.js"></script>
  <script src="/public/core/csrf.service.js"></script>
  <script src="/public/core/api.service.js"></script>
  <script src="/public/services/catalogo.service.js"></script>
  <script src="/public/services/favorito.service.js"></script>
  <script src="/public/services/avaliacao.service.js"></script>
  <script src="/public/services/carrinho.service.js"></script>
  <script src="/public/services/cliente.service.js"></script>
  <script src="/public/services/pagina.service.js"></script>
  <script src="/public/services/loja.service.js"></script>
  <script src="/public/services/frete.service.js"></script>
  <script src="/public/services/pedido.service.js"></script>

  <script src="/public/components/campo-csrf/campo-csrf.js"></script>
  <script src="/public/components/navbar/navbar.js"></script>
  <script src="/public/components/footer/footer.js"></script>
  <script src="/public/components/whatsapp-float/whatsapp-float.js"></script>
  <script src="/public/components/toast/toast.js"></script>
  <script src="/public/components/modal/modal.js"></script>
  <script src="/public/components/favorito/favorito.js"></script>
  <script src="/public/components/produto-card/produto-card.js"></script>
  <script src="/public/components/produto-pagina/produto-pagina.js"></script>

  <script src="/public/app/produto.app.js"></script>
</body>
</html>
