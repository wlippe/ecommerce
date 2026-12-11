(() => {
  'use strict';

  // <app-recuperar-senha area="conta?">: pede o e-mail para enviar o link de redefinição (POST nativo).
  // Sem area, é o formulário do painel (/admin/...); com area="conta", o da loja (/conta/...).
  angular
    .module('luci.recuperar-senha', ['luci.campo-csrf'])
    .component('appRecuperarSenha', {
      templateUrl: '/public/components/recuperar-senha/recuperar-senha.html',
      bindings: {
        area: '@?'
      },
      controller: 'RecuperarSenhaController'
    });

  class RecuperarSenhaController {

    // Começa com o formulário do painel (/admin).
    constructor() {
      this.acao = '/admin/recuperar-senha';
      this.linkVoltar = '/admin/login';
    }

    // Com area="conta", troca a ação e o link de volta para os da loja.
    $onChanges(mudancas) {
      if (mudancas.area && this.area === 'conta') {
        this.acao = '/conta/recuperar-senha';
        this.linkVoltar = '/conta/entrar';
      }
    }

  }

  angular
    .module('luci.recuperar-senha')
    .controller('RecuperarSenhaController', RecuperarSenhaController);
})();
