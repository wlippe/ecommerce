// <app-toast notificacao="obj">: aviso no canto da tela.
// Cada novo objeto { texto: '...' } recebido em `notificacao` mostra o aviso de novo,
// mesmo que o texto seja igual ao anterior (o pai cria um objeto novo a cada chamada).
(function () {
  'use strict';

  angular
    .module('luci.toast', [])
    .component('appToast', {
      templateUrl: '/public/components/toast/toast.html',
      bindings: {
        notificacao: '<'    // { texto: string }
      },
      controller: ToastController
    });

  ToastController.$inject = ['$element', '$timeout'];
  function ToastController($element, $timeout) {
    var ctrl = this;
    ctrl.texto = '';

    ctrl.$onChanges = function (mudancas) {
      if (!mudancas.notificacao || !ctrl.notificacao) { return; }
      ctrl.texto = ctrl.notificacao.texto;
      // espera o texto entrar no DOM antes de mostrar
      $timeout(function () {
        var elemento = $element[0].querySelector('.toast');
        bootstrap.Toast.getOrCreateInstance(elemento).show();
      });
    };
  }
})();
