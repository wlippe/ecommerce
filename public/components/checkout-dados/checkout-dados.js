(() => {
  'use strict';

  // <app-checkout-dados dados="{nome, email, telefone, cpf}" on-alterar="fn(dados)">: etapa 1 do checkout. Edita uma cópia
  // e devolve um objeto novo a cada mudança; o e-mail é o da conta (só leitura).
  angular
    .module('luci.checkout-dados', ['luci.core'])
    .component('appCheckoutDados', {
      templateUrl: '/public/components/checkout-dados/checkout-dados.html',
      bindings: {
        dados: '<',
        onAlterar: '&'
      },
      controller: 'CheckoutDadosController'
    });

  class CheckoutDadosController {

    constructor() {
      this.form = {};
    }

    $onChanges(mudancas) {
      if (mudancas.dados) {
        this.form = Object.assign({}, this.dados);
      }
    }

    alterou() {
      this.onAlterar({ dados: Object.assign({}, this.form) });
    }

  }

  angular
    .module('luci.checkout-dados')
    .controller('CheckoutDadosController', CheckoutDadosController);
})();
