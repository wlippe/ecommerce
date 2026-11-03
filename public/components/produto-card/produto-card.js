(() => {
  'use strict';

  angular
    .module('luci.produto-card', ['luci.core'])
    .component('appProdutoCard', {
      templateUrl: '/public/components/produto-card/produto-card.html',
      bindings: {
        produto: '<',
        tamanhos: '<',
        filtros: '<',
        onAbrir: '&'
      },
      controller: 'ProdutoCardController'
    });

  class ProdutoCardController {

    static get $inject() {
      return ['CatalogoService'];
    }

    constructor(CatalogoService) {
      this.catalogoService = CatalogoService;
      this.opcoesTamanho = [];
    }

    $onChanges(mudancas) {
      if (mudancas.produto || mudancas.tamanhos || mudancas.filtros) {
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

      this.pontos = produto.cores.slice(0, 5).map((cor) => ({
        nome: cor.nome,
        hex: cor.hex,
        match: filtrandoPorCor && casam.indexOf(cor.nome) > -1
      }));

      this.rotuloCores = produto.cores.length + (produto.cores.length === 1 ? ' cor' : ' cores');

      this.opcoesTamanho = this.catalogoService.gradeDoProduto(produto, this.tamanhos).map((nome) => ({
        nome: nome,
        disponivel: this.catalogoService.temTamanho(produto, nome)
      }));
    }

    abrir() {
      this.onAbrir({ produto: this.produto });
    }

    teclar(evento) {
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
