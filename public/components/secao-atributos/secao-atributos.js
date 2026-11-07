(() => {
  'use strict';

  // <app-secao-atributos tamanhos="..." modelagens="..." cores="..." on-gerenciar="fn(tipo)">: opções de produto, um card por tipo.
  // A engrenagem de cada card emite o tipo ('tamanhos', 'modelagens' ou 'cores') para o painel abrir o modal dele.
  angular
    .module('luci.secao-atributos', [])
    .component('appSecaoAtributos', {
      templateUrl: '/public/components/secao-atributos/secao-atributos.html',
      bindings: {
        tamanhos: '<',
        modelagens: '<',
        cores: '<',
        onGerenciar: '&'
      }
    });
})();
