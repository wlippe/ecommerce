(() => {
  'use strict';

  // <app-redefinir-senha aviso="{tipo, texto}" token="...">: nova senha e confirmação (POST nativo);
  // o token vem do link enviado por e-mail.
  angular
    .module('luci.redefinir-senha', ['luci.campo-csrf'])
    .component('appRedefinirSenha', {
      templateUrl: '/public/components/redefinir-senha/redefinir-senha.html',
      bindings: {
        aviso: '<',
        token: '@'
      },
      controller: 'RedefinirSenhaController'
    });

  class RedefinirSenhaController {

    constructor() {
      this.senha = '';
      this.confirmacao = '';
      this.mostrarSenha = false;
    }

    alternarSenha() {
      this.mostrarSenha = !this.mostrarSenha;
    }

    isIguais() {
      return !!this.senha && this.senha === this.confirmacao;
    }

  }

  angular
    .module('luci.redefinir-senha')
    .controller('RedefinirSenhaController', RedefinirSenhaController);
})();
