(() => {
  'use strict';

  angular.module('luci.admin', [
    'luci.core',
    'luci.campo-csrf',
    'luci.navbar',
    'luci.footer',
    'luci.login-intro',
    'luci.login-form',
    'luci.recuperar-senha',
    'luci.redefinir-senha',
    'luci.login'
  ]);
})();
