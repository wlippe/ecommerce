(() => {
  'use strict';

  // <app-modal-pedido aberto pedido carregando on-fechar on-acao="fn(acao, dados)" on-aviso="fn(texto, tipo)">: detalhe do pedido no
  // painel, todo vindo da fotografia gravada na compra, com as três situações, a linha do tempo, os e-mails e os botões só das ações
  // que o servidor permite (pedido.acoes); rastreio e nota têm formulário aqui. Quem abriu confirma e executa a ação.
  angular
    .module('luci.modal-pedido', ['luci.core', 'luci.modal', 'luci.status'])
    .component('appModalPedido', {
      templateUrl: '/public/components/modal-pedido/modal-pedido.html',
      bindings: {
        aberto: '<',
        pedido: '<',
        carregando: '<',
        onFechar: '&',
        onAcao: '&',
        onAviso: '&'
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
      this.botoes = [];
      this.datas = {};
      this.form = { rastreio: '', numero: '', chave: '' };
      this.idFormulario = null;
    }

    $onChanges() {
      const pedido = this.pedido || {};
      this.titulo = pedido.id ? 'Pedido nº ' + pedido.id : 'Pedido';
      this.classe = this.pedidoService.classeSituacao(pedido.situacao);
      this.classePagamento = this.pedidoService.classePagamento(pedido.pagamentoSituacao);
      this.classeEnvio = this.pedidoService.classeEnvio(pedido.envioSituacao);
      this.botoes = this.pedidoService.botoesAcoes(pedido);
      this.datas = {
        pagoEm: this.pedidoService.formatarData(pedido.pagoEm, true),
        postadoEm: this.pedidoService.formatarData(pedido.postadoEm, true),
        entregueEm: this.pedidoService.formatarData(pedido.entregueEm, true),
        canceladoEm: this.pedidoService.formatarData(pedido.canceladoEm, true)
      };
      this.chaveNota = String(pedido.notaChave || '').replace(/(\d{4})(?=\d)/g, '$1 ');
      // Outro pedido aberto limpa os formulários; o mesmo pedido recarregado depois de uma ação mantém o que foi digitado.
      if (pedido.id !== this.idFormulario) {
        this.idFormulario = pedido.id;
        this.form = { rastreio: '', numero: '', chave: '' };
      }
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

    temAcao(acao) {
      return this.botoes.some((b) => b.acao === acao);
    }

    // Confere o básico dos formulários (o servidor valida de novo) e pede a ação a quem abriu o modal.
    acionar(acao) {
      let dados = null;
      if (acao === 'postar' && !this.pedido.retirada) {
        const rastreio = String(this.form.rastreio || '').trim();
        if (!rastreio) {
          this.onAviso({ texto: 'Informe o código de rastreio.', tipo: 'erro' });
          return;
        }
        dados = { rastreio: rastreio };
      }
      if (acao === 'nota') {
        const numero = String(this.form.numero || '').replace(/\D/g, '');
        const chave = String(this.form.chave || '').replace(/\D/g, '');
        if (!numero || chave.length !== 44) {
          this.onAviso({ texto: 'Informe o número da nota e os 44 dígitos da chave de acesso.', tipo: 'erro' });
          return;
        }
        dados = { numero: numero, chave: chave };
      }
      this.onAcao({ acao: acao, dados: dados });
    }

  }

  angular
    .module('luci.modal-pedido')
    .controller('ModalPedidoController', ModalPedidoController);
})();
