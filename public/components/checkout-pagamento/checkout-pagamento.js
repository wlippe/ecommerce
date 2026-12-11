(() => {
  'use strict';

  // <app-checkout-pagamento recebimentos="[{id, tipo, nome, desconto, expiracao}]" escolhido="id" on-escolher="fn(id)">: etapa 3 do checkout. Os
  // meios disponíveis em radio; sem nenhum, o aviso de pagamento indisponível (o container não deixa avançar).
  // A ajuda (prazo e desconto) vem do PagamentoService.ajudaMeio, com os dados do próprio meio.
  const ICONES = {
    1: 'bi-qr-code',
    2: 'bi-qr-code-scan',
    3: 'bi-credit-card'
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

    // Serviços injetados no controller.
    static get $inject() {
      return ['PagamentoService'];
    }

    // Começa sem meio selecionado.
    constructor(PagamentoService) {
      this.pagamentoService = PagamentoService;
      this.selecionado = null;
    }

    // Acompanha o meio escolhido pelo container.
    $onChanges(mudancas) {
      if (mudancas.escolhido) {
        this.selecionado = this.escolhido;
      }
    }

    // Texto de ajuda do meio (prazo e desconto).
    ajuda(meio) {
      return this.pagamentoService.ajudaMeio(meio);
    }

    // Ícone do tipo de pagamento.
    icone(tipo) {
      return ICONES[tipo] || 'bi-cash-coin';
    }

  }

  angular
    .module('luci.checkout-pagamento')
    .controller('CheckoutPagamentoController', CheckoutPagamentoController);
})();
