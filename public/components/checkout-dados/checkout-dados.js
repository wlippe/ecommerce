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

    // Começa com o formulário vazio.
    constructor() {
      this.form = {};
    }

    // Copia os dados recebidos para edição.
    $onChanges(mudancas) {
      if (mudancas.dados) {
        this.form = Object.assign({}, this.dados);
      }
    }

    // Devolve ao container uma cópia nova dos dados editados.
    alterou() {
      this.onAlterar({ dados: Object.assign({}, this.form) });
    }

  }

  angular
    .module('luci.checkout-dados')
    .controller('CheckoutDadosController', CheckoutDadosController);
})();
