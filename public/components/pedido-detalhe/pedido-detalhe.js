(() => {
  'use strict';

  // <app-pedido-detalhe pedido="ModelPedido" on-copiar="fn(texto)">: detalhe do pedido do cliente, todo vindo da fotografia
  // gravada na compra: situação, prazo e instruções do PIX (com "Copiar chave", que o container executa), o acompanhamento
  // (pagamento, envio, rastreio e datas), itens, valores, entrega, comprador e os termos aceitos. Serve de comprovante: o botão
  // "Imprimir" abre a impressão do navegador, e o CSS de impressão esconde o que não faz parte (topo, rodapé e botões) e mostra os dados da loja.
  angular
    .module('luci.pedido-detalhe', ['luci.core', 'luci.status'])
    .component('appPedidoDetalhe', {
      templateUrl: '/public/components/pedido-detalhe/pedido-detalhe.html',
      bindings: {
        pedido: '<',
        onCopiar: '&'
      },
      controller: 'PedidoDetalheController'
    });

  class PedidoDetalheController {

    static get $inject() {
      return ['$window', 'FreteService', 'PagamentoService', 'PedidoService', 'LOJA'];
    }

    constructor($window, FreteService, PagamentoService, PedidoService, LOJA) {
      this.$window = $window;
      this.loja = LOJA;
      this.freteService = FreteService;
      this.pagamentoService = PagamentoService;
      this.pedidoService = PedidoService;
    }

    imprimir() {
      this.$window.print();
    }

    $onChanges() {
      const pedido = this.pedido || {};
      this.aguardando = pedido.situacao === this.pedidoService.SITUACAO_AGUARDANDO;
      this.classe = this.pedidoService.classeSituacao(pedido.situacao);
      this.classePagamento = this.pedidoService.classePagamento(pedido.pagamentoSituacao);
      this.classeEnvio = this.pedidoService.classeEnvio(pedido.envioSituacao);
      this.pagoEm = this.pedidoService.formatarData(pedido.pagoEm, true);
      this.postadoEm = this.pedidoService.formatarData(pedido.postadoEm, true);
      this.entregueEm = this.pedidoService.formatarData(pedido.entregueEm, true);
      this.criadoEm = this.pedidoService.formatarData(pedido.criadoEm, true);
      this.expiraEm = this.pedidoService.formatarData(pedido.expiraEm, false);
      this.chave = this.pagamentoService.formatarChave(pedido.pixTipo, pedido.pixChave);
      this.prazo = this.freteService.rotuloPrazo(pedido.prazo || 0);
      this.cep = this.freteService.formatarCep(pedido.cep);
      this.telefone = String(pedido.telefone || '').replace(/^(\d{2})(\d{4,5})(\d{4})$/, '($1) $2-$3');
    }

  }

  angular
    .module('luci.pedido-detalhe')
    .controller('PedidoDetalheController', PedidoDetalheController);
})();
