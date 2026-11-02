(() => {
  'use strict';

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
      this.erro = parametros.get('erro') === '1';
    }

  }

  angular
    .module('luci.login')
    .controller('LoginController', LoginController);
})();
