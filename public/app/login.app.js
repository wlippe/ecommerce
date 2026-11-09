(() => {
  'use strict';

  angular.module('luci.app.login', [
    'luci.core',
    'luci.campo-csrf',
    'luci.navbar',
    'luci.footer',
    'luci.login-intro',
    'luci.login-form',
    'luci.login-codigo',
    'luci.recuperar-senha',
    'luci.redefinir-senha',
    'luci.toast',
    'luci.login'
  ]);
})();
