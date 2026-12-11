(() => {
  'use strict';

  // <app-login-codigo>: segunda etapa do login do painel (POST nativo): código de 6 dígitos do aplicativo autenticador
  // ou um código de recuperação. O pendente da senha vale 5 minutos.

  angular
    .module('luci.login-codigo', ['luci.campo-csrf'])
    .component('appLoginCodigo', {
      templateUrl: '/public/components/login-codigo/login-codigo.html',
      controller: 'LoginCodigoController'
    });

  class LoginCodigoController {

    // Começa pedindo o código do aplicativo.
    constructor() {
      this.recuperacao = false;
    }

    // Troca entre código do aplicativo e código de recuperação.
    alternarRecuperacao() {
      this.recuperacao = !this.recuperacao;
    }

  }

  angular
    .module('luci.login-codigo')
    .controller('LoginCodigoController', LoginCodigoController);
})();
