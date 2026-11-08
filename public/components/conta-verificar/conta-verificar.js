(() => {
  'use strict';

  // <app-conta-verificar token situacao="confirmar|verificado|erro|sem-token" cliente="..." reenviando on-reenviar="fn()">:
  // confirmação do e-mail aberta pelo link; o botão envia o token (POST nativo). Com link inválido, o cliente logado pede outro.
  angular
    .module('luci.conta-verificar', ['luci.campo-csrf'])
    .component('appContaVerificar', {
      templateUrl: '/public/components/conta-verificar/conta-verificar.html',
      bindings: {
        token: '@',
        situacao: '@',
        cliente: '<',
        reenviando: '<',
        onReenviar: '&'
      }
    });
})();
