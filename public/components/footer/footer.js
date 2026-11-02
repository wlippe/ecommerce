// <app-footer>: rodapé do site, em dois modos.
//
//   Completo (padrão):  <app-footer admin-href="login.html">
//   Simples:            <app-footer modo="simples" texto="Área administrativa">
(function () {
  'use strict';

  angular
    .module('luci.footer', [])
    .component('appFooter', {
      templateUrl: '/public/components/footer/footer.html',
      bindings: {
        modo: '@?',        // 'simples' mostra só "© ano · texto"
        texto: '@?',       // (simples) texto depois do ano
        adminHref: '@?'    // (completo) destino do "Acesso administrativo"
      },
      controller: FooterController
    });

  function FooterController() {
    var ctrl = this;
    ctrl.ano = new Date().getFullYear();
    ctrl.simples = false;

    ctrl.$onChanges = function (mudancas) {
      if (mudancas.modo) {
        ctrl.simples = ctrl.modo === 'simples';
      }
    };
  }
})();
