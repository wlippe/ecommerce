(() => {
  'use strict';

  // <app-conta-entrar voltar="/caminho?">: login do cliente na loja (POST nativo); voltar é a página para onde ir depois.
  angular
    .module('luci.conta-entrar', ['luci.campo-csrf'])
    .component('appContaEntrar', {
      templateUrl: '/public/components/conta-entrar/conta-entrar.html',
      bindings: {
        voltar: '@?'
      },
      controller: 'ContaEntrarController'
    });

  class ContaEntrarController {

    constructor() {
      this.mostrarSenha = false;
      this.linkCadastro = '/conta/cadastro';
    }

    $onChanges(mudancas) {
      if (mudancas.voltar) {
        this.linkCadastro = '/conta/cadastro' + (this.voltar ? '?voltar=' + encodeURIComponent(this.voltar) : '');
      }
    }

    alternarSenha() {
      this.mostrarSenha = !this.mostrarSenha;
    }

  }

  angular
    .module('luci.conta-entrar')
    .controller('ContaEntrarController', ContaEntrarController);
})();
