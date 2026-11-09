(() => {
  'use strict';

  angular.module('luci.app.pedidos', [
    'luci.core',
    'luci.campo-csrf',
    'luci.navbar',
    'luci.footer',
    'luci.toast',
    'luci.status',
    'luci.pedido-lista',
    'luci.pedido-detalhe',
    'luci.modal-arrependimento',
    'luci.pedidos'
  ]);
})();
