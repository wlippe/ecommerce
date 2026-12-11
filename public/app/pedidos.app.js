(() => {
  'use strict';

  angular.module('luci.app.pedidos', [
    'luci.core',
    'luci.campo-csrf',
    'luci.navbar',
    'luci.footer',
    'luci.toast',
    'luci.status',
    'luci.qr-codigo',
    'luci.pedido-lista',
    'luci.pedido-detalhe',
    'luci.modal-arrependimento',
    'luci.modal-confirm',
    'luci.conta-enderecos',
    'luci.modal-endereco',
    'luci.minha-conta',
    'luci.favoritos',
    'luci.atendimento',
    'luci.modal-chamado',
    'luci.pedidos'
  ]);
})();
