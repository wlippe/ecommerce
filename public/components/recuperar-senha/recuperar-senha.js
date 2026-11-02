(() => {
  'use strict';

  // <app-recuperar-senha>: pede o e-mail para enviar o link de redefinição (POST nativo).
  angular
    .module('luci.recuperar-senha', ['luci.campo-csrf'])
    .component('appRecuperarSenha', {
      templateUrl: '/public/components/recuperar-senha/recuperar-senha.html'
    });
})();
