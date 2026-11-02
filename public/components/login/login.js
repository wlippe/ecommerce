(() => {
  'use strict';

  const ERRO_CREDENCIAIS = '1';
  const ERRO_SESSAO = 'sessao';
  const MENSAGEM_SESSAO = 'Sua sessão expirou. Tente entrar novamente.';

  angular
    .module('luci.login', ['luci.navbar', 'luci.footer', 'luci.login-intro', 'luci.login-form'])
    .component('appLogin', {
      templateUrl: '/public/components/login/login.html',
      bindings: {
        mensagem: '@?'
      },
      controller: 'LoginController'
    });

  class LoginController {

    static get $inject() {
      return ['$window'];
    }

    constructor($window) {
      const parametros = new URLSearchParams($window.location.search);
      this.codigoErro = parametros.get('erro');
      this.erro = this.codigoErro === ERRO_CREDENCIAIS || this.codigoErro === ERRO_SESSAO;
    }

    // ?erro=sessao vem do servidor quando o token CSRF do formulário expirou.
    $onInit() {
      if (this.codigoErro === ERRO_SESSAO && !this.mensagem) {
        this.mensagem = MENSAGEM_SESSAO;
      }
    }

  }

  angular
    .module('luci.login')
    .controller('LoginController', LoginController);
})();
