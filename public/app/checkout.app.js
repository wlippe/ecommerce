(() => {
  'use strict';

  angular.module('luci.app.checkout', [
    'luci.core',
    'luci.campo-csrf',
    'luci.navbar',
    'luci.footer',
    'luci.toast',
    'luci.checkout-dados',
    'luci.checkout-entrega',
    'luci.checkout-pagamento',
    'luci.checkout-revisao',
    'luci.checkout'
  ]);
})();
