(() => {
  'use strict';

  angular
    .module('luci.login-form', ['luci.campo-csrf'])
    .component('appLoginForm', {
      templateUrl: '/public/components/login-form/login-form.html',
      bindings: {
        erro: '<',
        mensagem: '@?'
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
