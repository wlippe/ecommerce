(() => {
  'use strict';

  angular
    .module('luci.secao-atributos', [])
    .component('appSecaoAtributos', {
      templateUrl: '/public/components/secao-atributos/secao-atributos.html',
      bindings: {
        tamanhos: '<',
        cores: '<',
        onGerenciar: '&'
      }
    });
})();
