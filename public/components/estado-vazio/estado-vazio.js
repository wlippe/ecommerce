// <app-estado-vazio>: mensagem de "nada encontrado" com sugestões de produtos.
(function () {
  'use strict';

  angular
    .module('luci.estado-vazio', ['luci.core'])
    .component('appEstadoVazio', {
      templateUrl: '/public/components/estado-vazio/estado-vazio.html',
      bindings: {
        sugestoes: '<',   // lista de produtos sugeridos
        onAbrir: '&',     // onAbrir({produto})
        onLimpar: '&'
      },
      controller: EstadoVazioController
    });

  EstadoVazioController.$inject = ['ProdutosService'];
  function EstadoVazioController(ProdutosService) {
    this.preco = ProdutosService.precoEfetivo;
  }
})();
