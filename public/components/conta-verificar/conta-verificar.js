(() => {
  'use strict';

  // <app-conta-verificar token situacao="confirmar|verificado|erro|sem-token" cliente="..." reenviando on-reenviar="fn()" tipo="email">:
  // confirmação do e-mail aberta pelo link; o botão envia o token (POST nativo). Com link inválido, o cliente logado pede outro.
  // Com tipo="email" é a troca do e-mail da conta (/conta/confirmar-email), sem reenvio; com tipo="aviso", o cancelamento dos avisos de reposição (E51); com tipo="newsletter", a confirmação da inscrição (E55); com tipo="descadastro", o cancelamento da inscrição (E55).
  angular
    .module('luci.conta-verificar', ['luci.campo-csrf'])
    .component('appContaVerificar', {
      templateUrl: '/public/components/conta-verificar/conta-verificar.html',
      bindings: {
        token: '@',
        situacao: '@',
        tipo: '@',
        cliente: '<',
        reenviando: '<',
        onReenviar: '&'
      },
      controller: class ContaVerificarController {

        // Tela da troca do e-mail da conta (/conta/confirmar-email), sem reenvio.
        isTrocaEmail() {
          return this.tipo === 'email';
        }

        // E51: tela do link de descadastro dos avisos de reposição (/conta/aviso/cancelar), sem login
        isAviso() {
          return this.tipo === 'aviso';
        }

        // E55: tela do link de confirmação da newsletter (/newsletter/confirmar), sem login
        isNewsletter() {
          return this.tipo === 'newsletter';
        }

        // E55: tela do link de descadastro da newsletter (/newsletter/descadastrar), sem login
        isDescadastro() {
          return this.tipo === 'descadastro';
        }

      }
    });
})();
