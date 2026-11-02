(function () {
  'use strict';
  angular
    .module('luci.alerta-estoque', [])
    .component('appAlertaEstoque', {
      templateUrl: '/public/components/alerta-estoque/alerta-estoque.html',
      bindings: {
        tipo: '@',
        nome: '@',
        detalhe: '@',
        quantidade: '<'
      }
    });
})();
