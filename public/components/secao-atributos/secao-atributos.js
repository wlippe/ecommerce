(() => {
  'use strict';

  // <app-secao-atributos tamanhos="..." modelagens="..." categorias="..." cores="..." on-gerenciar="fn(tipo)">: opções de produto, um card por tipo.
  // A engrenagem de cada card emite o tipo ('tamanhos', 'modelagens', 'categorias' ou 'cores') para o painel abrir o modal dele.
  angular
    .module('luci.secao-atributos', [])
    .component('appSecaoAtributos', {
      templateUrl: '/public/components/secao-atributos/secao-atributos.html',
      bindings: {
        tamanhos: '<',
        modelagens: '<',
        categorias: '<',
        comCategorias: '<',
        cores: '<',
        onGerenciar: '&'
      }
    });
})();
