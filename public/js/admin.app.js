// Módulo raiz da área administrativa (login.html): reaproveita navbar e footer do catálogo.
(function () {
  'use strict';

  angular.module('luci.admin', [
    'luci.navbar',
    'luci.footer',
    'luci.login-intro',
    'luci.login-form',
    'luci.login'
  ]);
})();
