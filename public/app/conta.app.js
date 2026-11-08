(() => {
  'use strict';

  angular.module('luci.app.conta', [
    'luci.core',
    'luci.campo-csrf',
    'luci.navbar',
    'luci.footer',
    'luci.toast',
    'luci.conta-entrar',
    'luci.conta-cadastro',
    'luci.conta-verificar',
    'luci.recuperar-senha',
    'luci.redefinir-senha',
    'luci.conta'
  ]);
})();
