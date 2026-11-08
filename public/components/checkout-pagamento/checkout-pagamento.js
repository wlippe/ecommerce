(() => {
  'use strict';

  // <app-checkout-pagamento recebimentos="[{id, tipo, nome}]" escolhido="id" on-escolher="fn(id)">: etapa 3 do checkout. Os
  // meios disponíveis em radio; sem nenhum, o aviso de pagamento indisponível (o container não deixa avançar).
  const AJUDAS = {
    1: 'Os dados para o PIX aparecem depois de finalizar. A loja confirma o pagamento.'
  };
  const ICONES = {
    1: 'bi-qr-code'
  };

  angular
    .module('luci.checkout-pagamento', ['luci.core'])
    .component('appCheckoutPagamento', {
      templateUrl: '/public/components/checkout-pagamento/checkout-pagamento.html',
      bindings: {
        recebimentos: '<',
        escolhido: '<',
        onEscolher: '&'
      },
      controller: 'CheckoutPagamentoController'
    });

  class CheckoutPagamentoController {

    constructor() {
      this.selecionado = null;
    }

    $onChanges(mudancas) {
      if (mudancas.escolhido) {
        this.selecionado = this.escolhido;
      }
    }

    ajuda(tipo) {
      return AJUDAS[tipo] || '';
    }

    icone(tipo) {
      return ICONES[tipo] || 'bi-cash-coin';
    }

  }

  angular
    .module('luci.checkout-pagamento')
    .controller('CheckoutPagamentoController', CheckoutPagamentoController);
})();
