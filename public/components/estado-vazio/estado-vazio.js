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
      return ['CatalogoService'];
    }

    constructor(CatalogoService) {
      this.catalogoService = CatalogoService;
    }

    preco(produto) {
      return this.catalogoService.precoEfetivo(produto);
    }

  }

  angular
    .module('luci.estado-vazio')
    .controller('EstadoVazioController', EstadoVazioController);
})();
