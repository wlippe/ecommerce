// <app-login-form erro="true|false" mensagem="...">: formulário de login.
// Envia um POST normal para autenticar.php (a validação real é do servidor).
// Aqui ficam só o botão de mostrar/ocultar senha e o alerta de erro.
(function () {
  'use strict';

  angular
    .module('luci.login-form', [])
    .component('appLoginForm', {
      templateUrl: '/public/components/login-form/login-form.html',
      bindings: {
        erro: '<',        // true mostra o alerta
        mensagem: '@?'    // texto do alerta (opcional)
      },
      controller: LoginFormController
    });

  function LoginFormController() {
    var ctrl = this;
    ctrl.mostrarSenha = false;

    ctrl.alternarSenha = function () {
      ctrl.mostrarSenha = !ctrl.mostrarSenha;
    };
  }
})();
