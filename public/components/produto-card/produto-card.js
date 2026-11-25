(() => {
  'use strict';

  // Estoque total até este valor mostra "Últimas unidades" (o mesmo limite de estoque baixo do painel).
  const LIMITE_ULTIMAS = 5;

  // <app-produto-card produto tamanhos filtros exibir on-abrir="fn(produto)">: card do produto no catálogo.
  // exibir: o que o card mostra, o texto e o canto do selo de oferta (LojaService.card); sem ele, o padrão.
  angular
    .module('luci.produto-card', ['luci.core'])
    .component('appProdutoCard', {
      templateUrl: '/public/components/produto-card/produto-card.html',
      bindings: {
        produto: '<',
        tamanhos: '<',
        filtros: '<',
        exibir: '<',
        onAbrir: '&'
      },
      controller: 'ProdutoCardController'
    });

  class ProdutoCardController {

    static get $inject() {
      return ['CatalogoService', 'LojaService'];
    }

    constructor(CatalogoService, LojaService) {
      this.catalogoService = CatalogoService;
      this.lojaService = LojaService;
      this.opcoes = LojaService.cardPadrao;
      this.opcoesTamanho = [];
      this.indiceImagem = 0;
      this.navegar = false;
    }

    $onChanges(mudancas) {
      if (mudancas.exibir) {
        this.opcoes = this.exibir || this.lojaService.cardPadrao;
      }
      if (mudancas.produto || mudancas.tamanhos || mudancas.filtros || mudancas.exibir) {
        this.montar();
      }
    }

    montar() {
      const produto = this.produto;
      if (!produto) {
        return;
      }

      const filtrandoPorCor = !!(this.filtros && this.filtros.cores.length);
      const casam = this.catalogoService.coresCorrespondentes(produto, this.filtros).map((cor) => cor.nome);

      this.promo = this.catalogoService.ehPromocao(produto);
      this.classeOferta = 'badge-offer-' + this.opcoes.posicaoOferta;
      this.textoSelo = this.opcoes.textoOferta;
      if (this.promo && this.opcoes.oferta && produto.preco > 0) {
        const percentual = Math.round((1 - produto.precoPromocional / produto.preco) * 100);
        if (percentual > 0) {
          this.textoSelo = this.opcoes.textoOferta + ' −' + percentual + '%';
        }
      }
      // A opção "segundaImagem" de Personalizar site liga as setas para passar as fotos do card.
      this.navegar = !!this.opcoes.segundaImagem && !!produto.imagens && produto.imagens.length > 1;
      if (!this.navegar || !this.indiceImagem || this.indiceImagem >= produto.imagens.length) {
        this.indiceImagem = 0;
      }
      // Últimas unidades pelo disponível (as cores já vêm sem o reservado), não pelo físico.
      const disponivel = this.catalogoService.estoqueTotal(produto);
      this.ultimas = !!this.opcoes.ultimas && disponivel > 0 && disponivel <= LIMITE_ULTIMAS;

      this.pontos = produto.cores.slice(0, 5).map((cor) => ({
        nome: cor.nome,
        hex: cor.hex,
        match: filtrandoPorCor && casam.indexOf(cor.nome) > -1
      }));

      this.opcoesTamanho = this.catalogoService.gradeDoProduto(produto, this.tamanhos).map((nome) => ({
        nome: nome,
        disponivel: this.catalogoService.temTamanho(produto, nome)
      }));
    }

    // As setas não abrem o modal: o clique para no botão.
    passarImagem(evento, passo) {
      evento.stopPropagation();
      const total = this.produto.imagens.length;
      this.indiceImagem = (this.indiceImagem + passo + total) % total;
    }

    abrir() {
      this.onAbrir({ produto: this.produto });
    }

    teclar(evento) {
      if (evento.target !== evento.currentTarget) {
        return;
      }
      if (evento.key === 'Enter' || evento.key === ' ') {
        evento.preventDefault();
        this.abrir();
      }
    }

  }

  angular
    .module('luci.produto-card')
    .controller('ProdutoCardController', ProdutoCardController);
})();
