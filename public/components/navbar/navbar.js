// <app-navbar>: barra do topo, em dois modos.
//
//   Catálogo (padrão):  <app-navbar termo="..." on-buscar="fn(termo)">          marca + busca
//   Admin:              <app-navbar modo="admin" voltar-href="./"
//                                   voltar-texto="Voltar ao catálogo"
//                                   rotulo="Área administrativa">              link de voltar + rótulo
(function () {
  'use strict';

  angular
    .module('luci.navbar', [])
    .component('appNavbar', {
      templateUrl: '/public/components/navbar/navbar.html',
      bindings: {
        termo: '<',          // (catálogo) texto atual da busca, vindo do pai
        onBuscar: '&',       // (catálogo) avisa o pai a cada digitação
        modo: '@?',          // 'admin' ativa o modo administrativo
        voltarHref: '@?',    // (admin) destino do link de voltar
        voltarTexto: '@?',   // (admin) texto do link de voltar
        rotulo: '@?'         // (admin) rótulo à direita
      },
      controller: NavbarController
    });

  function NavbarController() {
    var ctrl = this;
    ctrl.valor = '';
    ctrl.admin = false;

    ctrl.$onChanges = function (mudancas) {
      // Se o pai limpar a busca (botão "Limpar"), o campo acompanha.
      if (mudancas.termo) {
        ctrl.valor = ctrl.termo || '';
      }
      if (mudancas.modo) {
        ctrl.admin = ctrl.modo === 'admin';
      }
    };

    ctrl.alterou = function () {
      ctrl.onBuscar({ termo: ctrl.valor });
    };
  }
})();
