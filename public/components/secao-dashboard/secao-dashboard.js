(() => {
  'use strict';

  angular
    .module('luci.secao-dashboard', ['luci.core'])
    .component('appSecaoDashboard', {
      templateUrl: '/public/components/secao-dashboard/secao-dashboard.html',
      bindings: {
        resumo: '<',
        produtos: '<',
        alertas: '<',
        ativa: '<',
        atendimento: '<',
        onIr: '&',
        onNovoProduto: '&',
        onAbrirPedido: '&',
        onAbrirChamado: '&',
        onAviso: '&'
      }
    });
})();
