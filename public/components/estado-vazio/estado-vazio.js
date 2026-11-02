(() => {
  'use strict';

  angular
    .module('luci.estado-vazio', ['luci.core'])
    .component('appEstadoVazio', {
      templateUrl: '/public/components/estado-vazio/estado-vazio.html',
      bindings: {
        sugestoes: '<',
        onAbrir: '&',
        onLimpar: '&'
      },
      controller: 'EstadoVazioController'
    });

  class EstadoVazioController {

    static get $inject() {
      return ['ProdutosService'];
    }

    constructor(ProdutosService) {
      this.produtosService = ProdutosService;
    }

    preco(produto) {
      return this.produtosService.precoEfetivo(produto);
    }

  }

  angular
    .module('luci.estado-vazio')
    .controller('EstadoVazioController', EstadoVazioController);
})();
