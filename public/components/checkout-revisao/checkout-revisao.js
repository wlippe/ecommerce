(() => {
  'use strict';

  // <app-checkout-revisao itens dados endereco frete recebimento cupom totais aceite on-aceite="fn(aceite)" on-ir="fn(etapa)">: etapa 4 do checkout
  // (o resumo antes de fechar). Itens (com o preço normal riscado e a economia), dados, entrega e pagamento, cada um com "Alterar"
  // para voltar à etapa, os dados legais da loja (só os não ocultos) e o aceite dos termos e da privacidade, só das páginas ativas (o estado fica no container).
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
        descontoPagamento: '<',
        cupom: '<',
        totais: '<',
        aceite: '<',
        onAceite: '&',
        onIr: '&'
      },
      controller: 'CheckoutRevisaoController'
    });

  class CheckoutRevisaoController {

    // Serviços injetados no controller.
    static get $inject() {
      return ['FreteService', 'PagamentoService', 'LOJA'];
    }

    // Lê da loja quais páginas de aceite estão ativas.
    constructor(FreteService, PagamentoService, LOJA) {
      this.freteService = FreteService;
      this.pagamentoService = PagamentoService;
      this.loja = LOJA;
      this.marcado = false;
      this.termos = LOJA.paginas.indexOf('termos') > -1;
      this.privacidade = LOJA.paginas.indexOf('privacidade') > -1;
    }

    // Prepara os textos formatados da revisão (CPF, telefone, CEP, prazo da reserva e da entrega).
    $onChanges() {
      const dados = this.dados || {};
      this.marcado = this.aceite === true;
      this.cpf = this.pagamentoService.formatarDocumento(dados.cpf);
      this.telefone = String(dados.telefone || '').replace(/^(\d{2})(\d{2})(\d{4,5})(\d{4})$/, '+$1 ($2) $3-$4');
      this.cep = this.freteService.formatarCep(this.endereco && this.endereco.cep);
      this.reserva = '2 horas';
      if (this.recebimento && this.recebimento.expiracao) {
        this.reserva = this.pagamentoService.rotuloExpiracao(this.recebimento.expiracao);
      }
      this.prazo = this.frete ? this.freteService.rotuloPrazo(this.frete.prazo) : '';
    }

  }

  angular
    .module('luci.checkout-revisao')
    .controller('CheckoutRevisaoController', CheckoutRevisaoController);
})();
