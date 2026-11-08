(() => {
  'use strict';

  // <app-redefinir-senha token="..." area="conta?">: nova senha e confirmação (POST nativo);
  // o token vem do link enviado por e-mail. Sem area, é o formulário do painel; com area="conta", o da loja.
  angular
    .module('luci.redefinir-senha', ['luci.campo-csrf'])
    .component('appRedefinirSenha', {
      templateUrl: '/public/components/redefinir-senha/redefinir-senha.html',
      bindings: {
        token: '@',
        area: '@?'
      },
      controller: 'RedefinirSenhaController'
    });

  class RedefinirSenhaController {

    constructor() {
      this.senha = '';
      this.confirmacao = '';
      this.mostrarSenha = false;
      this.acao = '/admin/redefinir-senha';
      this.linkRecuperar = '/admin/recuperar-senha';
      this.linkVoltar = '/admin/login';
    }

    $onChanges(mudancas) {
      if (mudancas.area && this.area === 'conta') {
        this.acao = '/conta/redefinir-senha';
        this.linkRecuperar = '/conta/recuperar-senha';
        this.linkVoltar = '/conta/entrar';
      }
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
