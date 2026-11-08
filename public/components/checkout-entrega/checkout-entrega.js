(() => {
  'use strict';

  // <app-checkout-entrega endereco opcoes escolhida="codigo" buscando cotando recalcular on-alterar="fn(endereco)" on-buscar
  // on-calcular on-escolher="fn(codigo)">: etapa 2 do checkout. CEP com "Buscar" (endereço pelo ViaCEP), cotação do frete com
  // as opções em radio e o endereço (escondido na retirada). Edita uma cópia e devolve um objeto novo a cada mudança.
  const UFS = ['AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI',
    'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'];

  angular
    .module('luci.checkout-entrega', ['luci.core'])
    .component('appCheckoutEntrega', {
      templateUrl: '/public/components/checkout-entrega/checkout-entrega.html',
      bindings: {
        endereco: '<',
        opcoes: '<',
        escolhida: '<',
        buscando: '<',
        cotando: '<',
        recalcular: '<',
        onAlterar: '&',
        onBuscar: '&',
        onCalcular: '&',
        onEscolher: '&'
      },
      controller: 'CheckoutEntregaController'
    });

  class CheckoutEntregaController {

    static get $inject() {
      return ['FreteService'];
    }

    constructor(FreteService) {
      this.freteService = FreteService;
      this.ufs = UFS;
      this.form = {};
      this.selecionada = null;
    }

    $onChanges(mudancas) {
      if (mudancas.endereco) {
        this.form = Object.assign({}, this.endereco);
      }
      if (mudancas.escolhida) {
        this.selecionada = this.escolhida;
      }
    }

    alterou() {
      this.onAlterar({ endereco: Object.assign({}, this.form) });
    }

    isRetirada() {
      const opcao = (this.opcoes || []).find((o) => o.codigo === this.escolhida);
      return !!(opcao && opcao.retirada);
    }

    rotuloPrazo(prazo) {
      return this.freteService.rotuloPrazo(prazo);
    }

  }

  angular
    .module('luci.checkout-entrega')
    .controller('CheckoutEntregaController', CheckoutEntregaController);
})();
