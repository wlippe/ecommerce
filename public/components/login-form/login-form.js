(() => {
  'use strict';

  // <app-login-form>: formulário de login (POST nativo).

  angular
    .module('luci.login-form', ['luci.campo-csrf'])
    .component('appLoginForm', {
      templateUrl: '/public/components/login-form/login-form.html',
      controller: 'LoginFormController'
    });

  class LoginFormController {

    // Começa com a senha oculta.
    constructor() {
      this.mostrarSenha = false;
    }

    // Mostra ou oculta a senha digitada.
    alternarSenha() {
      this.mostrarSenha = !this.mostrarSenha;
    }

  }

  angular
    .module('luci.login-form')
    .controller('LoginFormController', LoginFormController);
})();
