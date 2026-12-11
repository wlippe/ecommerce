(() => {
  'use strict';

  // <app-pedido-detalhe pedido="ModelPedido" on-copiar="fn(texto)" on-solicitar="fn()">: detalhe do pedido do cliente, todo vindo da fotografia
  // gravada na compra: situação, prazo e instruções do PIX (com "Copiar chave", que o container executa), o acompanhamento
  // (pagamento, envio, rastreio e datas), itens, valores, entrega, comprador e os termos aceitos. Serve de comprovante: o botão
  // "Imprimir" abre a impressão do navegador, e o CSS de impressão esconde o que não faz parte (topo, rodapé e botões) e mostra os dados da loja.
  // PIX automático (pagamento="cobrança", gerando-pix, on-copiar-codigo="fn(texto)", on-gerar-pix="fn()"): QR Code e copia e cola
  // enquanto aguarda; se a criação falhou, "Gerar PIX novamente". A consulta a cada 5 s fica no container.
  // Dentro do prazo, "Solicitar devolução ou troca" (E45) pede ao container que abra o modal; depois mostra a devolução ou troca com o
  // protocolo, os itens, as fotos (rota privada), o valor a devolver e o pedido de troca.
  // Avaliação (E54, on-avaliar="fn(item)"): cada item de pedido entregue mostra "Avaliar" ou a avaliação dele (nota, situação, motivo da
  // recusa, resposta da loja) com o lápis enquanto ela não foi publicada; o container abre o <app-modal-avaliacao>.
  // Rastreio (E29): os eventos da etiqueta do Melhor Envio (data, local e descrição) entram no cartão "Acompanhamento".
  // Cartão (E25; pagamento = a última cobrança): situação, bandeira, final e parcelas; recusado, a mensagem e "Tentar outro
  // cartão" (abre /checkout?pedido=N, a única tela com o SDK do Mercado Pago).
  angular
    .module('luci.pedido-detalhe', ['luci.core', 'luci.status', 'luci.qr-codigo'])
    .component('appPedidoDetalhe', {
      templateUrl: '/public/components/pedido-detalhe/pedido-detalhe.html',
      bindings: {
        pedido: '<',
        pagamento: '<',
        gerandoPix: '<',
        onCopiar: '&',
        onCopiarCodigo: '&',
        onGerarPix: '&',
        onSolicitar: '&',
        onDesistir: '&',
        onAvaliar: '&'
      },
      controller: 'PedidoDetalheController'
    });

  class PedidoDetalheController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$window', 'FreteService', 'PagamentoService', 'PedidoService', 'AvaliacaoService', 'LOJA'];
    }

    // Guarda os serviços usados na exibição do pedido.
    constructor($window, FreteService, PagamentoService, PedidoService, AvaliacaoService, LOJA) {
      this.$window = $window;
      this.loja = LOJA;
      this.freteService = FreteService;
      this.pagamentoService = PagamentoService;
      this.pedidoService = PedidoService;
      this.avaliacaoService = AvaliacaoService;
    }

    // Abre a impressão do navegador (o CSS de impressão esconde o que não faz parte do comprovante).
    imprimir() {
      this.$window.print();
    }

    // Calcula situações, datas, cobrança, rastreio e demais valores exibidos a partir do pedido.
    $onChanges() {
      const pedido = this.pedido || {};
      this.aguardando = pedido.situacao === this.pedidoService.SITUACAO_AGUARDANDO;
      this.pixAutomatico = this.pedidoService.isPixAutomatico(pedido);
      const cobranca = this.pagamento || {};
      this.pixPronto = cobranca.situacao === this.pedidoService.COBRANCA_AGUARDANDO && !!cobranca.copiaCola;
      this.pixRegeravel = !!cobranca.regeravel;
      this.cartao = this.pedidoService.isCartao(pedido);
      this.cartaoRecusado = this.cartao && this.pedidoService.isCartaoRecusado(this.pagamento);
      this.cartaoAguardando = this.cartao && !!this.pagamento && !this.cartaoRecusado && cobranca.situacao !== this.pedidoService.COBRANCA_APROVADA;
      this.classeCobranca = this.pedidoService.classeCobranca(cobranca.situacao);
      this.resumoCartao = this.pedidoService.resumoCartao(this.pagamento || pedido.cobranca);
      this.classe = this.pedidoService.classeSituacao(pedido.situacao);
      this.classePagamento = this.pedidoService.classePagamento(pedido.pagamentoSituacao);
      this.classeEnvio = this.pedidoService.classeEnvio(pedido.envioSituacao);
      this.pagoEm = this.pedidoService.formatarData(pedido.pagoEm, true);
      this.postadoEm = this.pedidoService.formatarData(pedido.postadoEm, true);
      this.entregueEm = this.pedidoService.formatarData(pedido.entregueEm, true);
      this.criadoEm = this.pedidoService.formatarData(pedido.criadoEm, true);
      this.arrependimentoAte = this.pedidoService.formatarData(pedido.arrependimentoAte, true);
      this.solicitacaoAte = this.pedidoService.formatarData(pedido.solicitacaoAte, true);
      this.devolucaoEm = this.pedidoService.formatarData(pedido.devolucao && pedido.devolucao.criadoEm, true);
      this.classeDevolucao = this.pedidoService.classeDevolucao(pedido.devolucao && pedido.devolucao.situacao);
      this.proximosPassos = this.pedidoService.proximosPassosDevolucao(pedido);
      this.expiraEm = this.pedidoService.formatarData(pedido.expiraEm, false);
      this.chave = this.pagamentoService.formatarChave(pedido.pixTipo, pedido.pixChave);
      this.prazo = this.freteService.rotuloPrazo(pedido.prazo || 0);
      this.cep = this.freteService.formatarCep(pedido.cep);
      this.telefone = String(pedido.telefone || '').replace(/^(\d{2})(\d{4,5})(\d{4})$/, '($1) $2-$3');
      this.eventosRastreio = ((pedido.entrega && pedido.entrega.eventos) || [])
        .map((e) => Object.assign({}, e, { data: this.pedidoService.formatarData(e.ocorridoEm, true) })).reverse();
    }

  }

  angular
    .module('luci.pedido-detalhe')
    .controller('PedidoDetalheController', PedidoDetalheController);
})();
