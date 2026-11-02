// <app-painel-topbar titulo="Visão geral" on-menu="fn()">: barra do topo do painel (menu no celular, caminho, data, avisos).
// Não é o <app-navbar> das outras telas: o painel tem outro layout (menu lateral + breadcrumb).
(function () {
  'use strict';

  angular
    .module('luci.painel-topbar', [])
    .component('appPainelTopbar', {
      templateUrl: '/public/components/painel-topbar/painel-topbar.html',
      bindings: {
        titulo: '<',    // nome da seção atual
        onMenu: '&'     // botão de abrir o menu (celular)
      },
      controller: function () {
        this.data = new Intl.DateTimeFormat('pt-BR', { day: '2-digit', month: 'short', year: 'numeric' }).format(new Date());
      }
    });
})();
