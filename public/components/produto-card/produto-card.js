(() => {
  'use strict';

  angular
    .module('luci.produto-card', ['luci.core'])
    .component('appProdutoCard', {
      templateUrl: '/public/components/produto-card/produto-card.html',
      bindings: {
        produto: '<',
        filtros: '<',
        onAbrir: '&'
      },
      controller: 'ProdutoCardController'
    });

  class ProdutoCardController {

    static get $inject() {
      return ['ProdutosService', 'CATALOGO_CONFIG'];
    }

    constructor(ProdutosService, config) {
      this.produtosService = ProdutosService;
      this.config = config;
    }

    $onChanges(mudancas) {
      if (mudancas.produto || mudancas.filtros) {
        this.montar();
      }
    }

    montar() {
      const produto = this.produto;
      if (!produto) {
        return;
      }

      const filtrandoPorCor = !!(this.filtros && this.filtros.cores.length);
      const casam = this.produtosService.coresCorrespondentes(produto, this.filtros).map((cor) => cor.name);

      this.promo = this.produtosService.ehPromocao(produto);

      this.pontos = produto.colors.slice(0, 5).map((cor) => ({
        nome: cor.name,
        hex: cor.hex,
        match: filtrandoPorCor && casam.indexOf(cor.name) > -1
      }));

      this.rotuloCores = produto.colors.length + (produto.colors.length === 1 ? ' cor' : ' cores');

      this.tamanhos = this.config.tamanhos.map((nome) => ({
        nome: nome,
        disponivel: this.produtosService.temTamanho(produto, nome)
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
