(() => {
  'use strict';

  // <app-checkout-entrega endereco opcoes escolhida="codigo" buscando cotando recalcular on-alterar="fn(endereco)" on-buscar
  // on-calcular on-escolher="fn(codigo)" salvos="ModelEndereco[]" salvo-id="id do endereço salvo escolhido ou null (outro)"
  // salvar="{marcar, apelido}" on-escolher-salvo="fn(id)" on-salvar="fn(salvar)">: etapa 2 do checkout. CEP com "Buscar" (endereço pelo ViaCEP), cotação do frete com
  // as opções em radio e o endereço (escondido na retirada). Com endereços salvos, escolhe entre eles ou "Outro endereço" (campos
  // como antes e o "Salvar este endereço"). Edita uma cópia e devolve um objeto novo a cada mudança.
  const LIMITE_ENDERECOS = 5;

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
        onEscolher: '&',
        comEnderecos: '<',
        salvos: '<',
        salvoId: '<',
        salvar: '<',
        onEscolherSalvo: '&',
        onSalvar: '&'
      },
      controller: 'CheckoutEntregaController'
    });

  class CheckoutEntregaController {

    // Serviços injetados no controller.
    static get $inject() {
      return ['FreteService', 'ClienteService'];
    }

    // Começa com "outro endereço" e formulário vazio.
    constructor(FreteService, ClienteService) {
      this.freteService = FreteService;
      this.clienteService = ClienteService;
      this.limite = LIMITE_ENDERECOS;
      this.opcaoSalvo = 'novo';
      this.formSalvar = { marcar: false, apelido: '' };
      this.ufs = FreteService.ufs;
      this.form = {};
      this.selecionada = null;
    }

    // Copia para edição o que o container mudou (endereço, salvo, opção de salvar, frete escolhido).
    $onChanges(mudancas) {
      if (mudancas.endereco) {
        this.form = Object.assign({}, this.endereco);
      }
      if (mudancas.salvoId) {
        this.opcaoSalvo = this.salvoId || 'novo';
      }
      if (mudancas.salvar) {
        this.formSalvar = Object.assign({ marcar: false, apelido: '' }, this.salvar);
      }
      if (mudancas.escolhida) {
        this.selecionada = this.escolhida;
      }
    }

    // Devolve ao container uma cópia nova do endereço editado.
    alterou() {
      this.onAlterar({ endereco: Object.assign({}, this.form) });
    }

    // Diz se um endereço salvo está escolhido.
    usandoSalvo() {
      return !!this.salvoId;
    }

    // Diz se o cliente já tem o máximo de endereços salvos.
    isLimite() {
      return (this.salvos || []).length >= LIMITE_ENDERECOS;
    }

    // Endereço em uma linha para a lista de salvos.
    resumo(endereco) {
      return this.clienteService.resumoEndereco(endereco);
    }

    // Avisa o container do endereço salvo escolhido (null = outro endereço).
    escolherSalvo() {
      this.onEscolherSalvo({ id: this.opcaoSalvo === 'novo' ? null : this.opcaoSalvo });
    }

    // Devolve a escolha de salvar o endereço.
    alterouSalvar() {
      this.onSalvar({ salvar: Object.assign({}, this.formSalvar) });
    }

    // Diz se a opção de frete escolhida é a retirada na loja.
    isRetirada() {
      const opcao = (this.opcoes || []).find((o) => o.codigo === this.escolhida);
      return !!(opcao && opcao.retirada);
    }

    // Texto do prazo de entrega em dias úteis.
    rotuloPrazo(prazo) {
      return this.freteService.rotuloPrazo(prazo);
    }

  }

  angular
    .module('luci.checkout-entrega')
    .controller('CheckoutEntregaController', CheckoutEntregaController);
})();
