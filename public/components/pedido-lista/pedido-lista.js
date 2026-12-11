(() => {
  'use strict';

  // <app-pedido-lista pedidos="ModelPedido[]">: os pedidos do cliente, do mais novo ao mais antigo, com número, data,
  // situação (expirado já vem calculado pelo servidor), total e o link para o detalhe.
  const CAPAS = 3;

  angular
    .module('luci.pedido-lista', ['luci.core', 'luci.status'])
    .component('appPedidoLista', {
      templateUrl: '/public/components/pedido-lista/pedido-lista.html',
      bindings: {
        pedidos: '<'
      },
      controller: 'PedidoListaController'
    });

  class PedidoListaController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['PedidoService'];
    }

    // Começa sem linhas.
    constructor(PedidoService) {
      this.pedidoService = PedidoService;
      this.linhas = [];
    }

    // Monta as linhas com data, situação, unidades e as primeiras capas de cada pedido.
    $onChanges() {
      this.linhas = (this.pedidos || []).map((p) => Object.assign({}, p, {
        data: this.pedidoService.formatarData(p.criadoEm, true),
        classe: this.pedidoService.classeSituacao(p.situacao),
        unidades: (p.itens || []).reduce((soma, item) => soma + item.quantidade, 0),
        capas: (p.itens || []).slice(0, CAPAS)
      }));
    }

  }

  angular
    .module('luci.pedido-lista')
    .controller('PedidoListaController', PedidoListaController);
})();
