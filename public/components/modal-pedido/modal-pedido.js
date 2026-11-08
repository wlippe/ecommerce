(() => {
  'use strict';

  // <app-modal-pedido aberto pedido carregando on-fechar>: detalhe do pedido no painel, todo vindo da fotografia gravada na compra
  // (itens, valores, comprador com CPF mascarado, entrega, pagamento), com a linha do tempo e os e-mails do pedido. Só leitura.
  angular
    .module('luci.modal-pedido', ['luci.core', 'luci.modal', 'luci.status'])
    .component('appModalPedido', {
      templateUrl: '/public/components/modal-pedido/modal-pedido.html',
      bindings: {
        aberto: '<',
        pedido: '<',
        carregando: '<',
        onFechar: '&'
      },
      controller: 'ModalPedidoController'
    });

  class ModalPedidoController {

    static get $inject() {
      return ['FreteService', 'PagamentoService', 'PedidoService', 'NotificacaoService'];
    }

    constructor(FreteService, PagamentoService, PedidoService, NotificacaoService) {
      this.freteService = FreteService;
      this.pagamentoService = PagamentoService;
      this.pedidoService = PedidoService;
      this.notificacaoService = NotificacaoService;
      this.titulo = 'Pedido';
      this.historico = [];
      this.notificacoes = [];
    }

    $onChanges() {
      const pedido = this.pedido || {};
      this.titulo = pedido.id ? 'Pedido nº ' + pedido.id : 'Pedido';
      this.classe = this.pedidoService.classeSituacao(pedido.situacao);
      this.criadoEm = this.pedidoService.formatarData(pedido.criadoEm, true);
      this.expiraEm = this.pedidoService.formatarData(pedido.expiraEm, true);
      this.chave = this.pagamentoService.formatarChave(pedido.pixTipo, pedido.pixChave);
      this.prazo = this.freteService.rotuloPrazo(pedido.prazo || 0);
      this.cep = this.freteService.formatarCep(pedido.cep);
      this.telefone = String(pedido.telefone || '').replace(/^(\d{2})(\d{4,5})(\d{4})$/, '($1) $2-$3');
      this.historico = (pedido.historico || []).map((e) => Object.assign({}, e, {
        data: this.pedidoService.formatarData(e.criadoEm, true),
        classe: this.pedidoService.classeSituacao(e.situacao)
      }));
      this.notificacoes = (pedido.notificacoes || []).map((n) => Object.assign({}, n, {
        data: this.pedidoService.formatarData(n.criadoEm, true),
        classe: this.notificacaoService.situacao(n).tipo
      }));
    }

  }

  angular
    .module('luci.modal-pedido')
    .controller('ModalPedidoController', ModalPedidoController);
})();
