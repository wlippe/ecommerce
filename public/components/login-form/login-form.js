(() => {
  'use strict';

  // <app-login-form aviso="{tipo, texto}">: formulário de login (POST nativo); aviso vem da query string.

  angular
    .module('luci.login-form', ['luci.campo-csrf'])
    .component('appLoginForm', {
      templateUrl: '/public/components/login-form/login-form.html',
      bindings: {
        aviso: '<'
      },
      controller: 'LoginFormController'
    });

  class LoginFormController {

    constructor() {
      this.mostrarSenha = false;
    }

    alternarSenha() {
      this.mostrarSenha = !this.mostrarSenha;
    }

  }

  angular
    .module('luci.login-form')
    .controller('LoginFormController', LoginFormController);
})();
