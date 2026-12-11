(() => {
  'use strict';

  angular
    .module('luci.estado-vazio', ['luci.core'])
    .component('appEstadoVazio', {
      templateUrl: '/public/components/estado-vazio/estado-vazio.html',
      bindings: {
        sugestoes: '<',
        filtrando: '<',
        onLimpar: '&'
      },
      controller: 'EstadoVazioController'
    });

  class EstadoVazioController {

    // Serviços injetados no controller.
    static get $inject() {
      return ['CatalogoService'];
    }

    // Guarda o serviço do catálogo.
    constructor(CatalogoService) {
      this.catalogoService = CatalogoService;
    }

    // Preço efetivo (promocional, se houver) do produto sugerido.
    preco(produto) {
      return this.catalogoService.precoEfetivo(produto);
    }

  }

  angular
    .module('luci.estado-vazio')
    .controller('EstadoVazioController', EstadoVazioController);
})();
