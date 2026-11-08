(() => {
  'use strict';

  // <app-checkout-revisao itens dados endereco frete recebimento on-ir="fn(etapa)">: etapa 4 do checkout, só leitura. Itens
  // (com o preço normal riscado e a economia), dados, entrega e pagamento, cada um com "Alterar" para voltar à etapa.
  angular
    .module('luci.checkout-revisao', ['luci.core'])
    .component('appCheckoutRevisao', {
      templateUrl: '/public/components/checkout-revisao/checkout-revisao.html',
      bindings: {
        itens: '<',
        dados: '<',
        endereco: '<',
        frete: '<',
        recebimento: '<',
        onIr: '&'
      },
      controller: 'CheckoutRevisaoController'
    });

  class CheckoutRevisaoController {

    static get $inject() {
      return ['FreteService', 'PagamentoService'];
    }

    constructor(FreteService, PagamentoService) {
      this.freteService = FreteService;
      this.pagamentoService = PagamentoService;
    }

    $onChanges() {
      const dados = this.dados || {};
      this.cpf = this.pagamentoService.formatarDocumento(dados.cpf);
      this.telefone = String(dados.telefone || '').replace(/^(\d{2})(\d{2})(\d{4,5})(\d{4})$/, '+$1 ($2) $3-$4');
      this.cep = this.freteService.formatarCep(this.endereco && this.endereco.cep);
      this.prazo = this.frete ? this.freteService.rotuloPrazo(this.frete.prazo) : '';
    }

  }

  angular
    .module('luci.checkout-revisao')
    .controller('CheckoutRevisaoController', CheckoutRevisaoController);
})();
