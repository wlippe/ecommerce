// <app-secao-atributos>: seção "Tamanhos e cores" (visão das opções cadastradas).
(function () {
  'use strict';

  angular
    .module('luci.secao-atributos', [])
    .component('appSecaoAtributos', {
      templateUrl: '/public/components/secao-atributos/secao-atributos.html',
      bindings: {
        tamanhos: '<',       // ['PP', 'P', ...]
        cores: '<',          // [{name, hex}]
        onGerenciar: '&'     // abre o modal de gerenciamento
      }
    });
})();
