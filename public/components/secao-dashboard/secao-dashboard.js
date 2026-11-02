// <app-secao-dashboard>: seção "Visão geral" (números, produtos recentes, alertas e ações rápidas).
(function () {
  'use strict';

  angular
    .module('luci.secao-dashboard', ['luci.core'])   // luci.core: filtro brl
    .component('appSecaoDashboard', {
      templateUrl: '/public/components/secao-dashboard/secao-dashboard.html',
      bindings: {
        resumo: '<',          // { produtos, unidades, baixo, semEstoque }
        produtos: '<',        // produtos recentes
        alertas: '<',         // { total, itens: [{tipo, nome, detalhe, quantidade}] }
        onIr: '&',            // onIr({secao})
        onNovoProduto: '&'
      }
    });
})();
