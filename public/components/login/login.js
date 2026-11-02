// <app-login>: view principal do login. Monta navbar (modo admin), painel de apresentação,
// formulário e footer (modo simples).
//
// A autenticação de verdade é feita no servidor PHP (o formulário envia um POST para autenticar.php).
// Aqui só se mostra o alerta de erro: quando o PHP redireciona de volta com ?erro=1, ou quando
// ele escreve a mensagem no atributo:  <app-login mensagem="E-mail ou senha incorretos.">
(function () {
  'use strict';

  angular
    .module('luci.login', ['luci.navbar', 'luci.footer', 'luci.login-intro', 'luci.login-form'])
    .component('appLogin', {
      templateUrl: '/public/components/login/login.html',
      bindings: {
        mensagem: '@?'   // mensagem de erro opcional vinda do servidor
      },
      controller: LoginController
    });

  LoginController.$inject = ['$window'];
  function LoginController($window) {
    var params = new URLSearchParams($window.location.search);
    this.erro = params.get('erro') === '1';
  }
})();
