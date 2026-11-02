(() => {
  'use strict';

  const ERRO_CREDENCIAIS = '1';
  const ERRO_SESSAO = 'sessao';
  const ERRO_BLOQUEADO = 'bloqueado';
  const MENSAGEM_SESSAO = 'Sua sessão expirou. Tente entrar novamente.';
  const MENSAGEM_BLOQUEADO = 'Muitas tentativas sem sucesso. Aguarde 15 minutos e tente novamente.';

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
      this.erro = [ERRO_CREDENCIAIS, ERRO_SESSAO, ERRO_BLOQUEADO].indexOf(this.codigoErro) > -1;
    }

    // ?erro=sessao vem do servidor quando o token CSRF do formulário expirou.
    $onInit() {
      if (this.codigoErro === ERRO_SESSAO && !this.mensagem) {
        this.mensagem = MENSAGEM_SESSAO;
      }
      if (this.codigoErro === ERRO_BLOQUEADO && !this.mensagem) {
        this.mensagem = MENSAGEM_BLOQUEADO;
      }
    }

  }

  angular
    .module('luci.login')
    .controller('LoginController', LoginController);
})();
