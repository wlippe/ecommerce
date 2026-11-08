(() => {
  'use strict';

  // <app-conta-cadastro voltar="/caminho?">: cadastro do cliente na loja (nome, e-mail, senha e confirmação; POST nativo).
  angular
    .module('luci.conta-cadastro', ['luci.campo-csrf'])
    .component('appContaCadastro', {
      templateUrl: '/public/components/conta-cadastro/conta-cadastro.html',
      bindings: {
        voltar: '@?'
      },
      controller: 'ContaCadastroController'
    });

  class ContaCadastroController {

    constructor() {
      this.senha = '';
      this.confirmacao = '';
      this.mostrarSenha = false;
      this.linkEntrar = '/conta/entrar';
    }

    $onChanges(mudancas) {
      if (mudancas.voltar) {
        this.linkEntrar = '/conta/entrar' + (this.voltar ? '?voltar=' + encodeURIComponent(this.voltar) : '');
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
    .module('luci.conta-cadastro')
    .controller('ContaCadastroController', ContaCadastroController);
})();
