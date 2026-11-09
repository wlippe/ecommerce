(() => {
  'use strict';

  // <app-modal-pedido aberto pedido carregando on-fechar on-acao="fn(acao, dados)" on-aviso="fn(texto, tipo)">: detalhe do pedido no
  // painel, todo vindo da fotografia gravada na compra, com as três situações, a linha do tempo, os e-mails e os botões só das ações
  // que o servidor permite (pedido.acoes); rastreio e nota têm formulário aqui. Quem abriu confirma e executa a ação.
  // Com devolução por arrependimento, a seção "Devolução" mostra o recibo e as ações dela (receber, avaliar os itens, recusar).
  // "Imprimir" (window.print) imprime só o pedido: o CSS de impressão esconde o painel e as ações e mostra os dados legais da loja.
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
      return ['$window', 'FreteService', 'PagamentoService', 'PedidoService', 'NotificacaoService', 'LOJA'];
    }

    constructor($window, FreteService, PagamentoService, PedidoService, NotificacaoService, LOJA) {
      this.$window = $window;
      this.loja = LOJA;
      this.freteService = FreteService;
      this.pagamentoService = PagamentoService;
      this.pedidoService = PedidoService;
      this.notificacaoService = NotificacaoService;
      this.titulo = 'Pedido';
      this.historico = [];
      this.notificacoes = [];
      this.botoes = [];
      this.botoesPedido = [];
      this.botoesDevolucao = [];
      this.datas = {};
      this.form = { rastreio: '', numero: '', chave: '', observacao: '', justificativa: '', retornos: {} };
      this.idFormulario = null;
    }

    $onChanges() {
      const pedido = this.pedido || {};
      this.titulo = pedido.id ? 'Pedido nº ' + pedido.id : 'Pedido';
      this.classe = this.pedidoService.classeSituacao(pedido.situacao);
      this.classePagamento = this.pedidoService.classePagamento(pedido.pagamentoSituacao);
      this.classeEnvio = this.pedidoService.classeEnvio(pedido.envioSituacao);
      this.botoes = this.pedidoService.botoesAcoes(pedido);
      this.botoesPedido = this.botoes.filter((b) => !b.devolucao);
      this.botoesDevolucao = this.botoes.filter((b) => b.devolucao);
      const devolucao = pedido.devolucao || null;
      this.classeDevolucao = this.pedidoService.classeDevolucao(devolucao && devolucao.situacao);
      this.devolucaoEm = this.pedidoService.formatarData(devolucao && devolucao.criadoEm, true);
      // Solicitada antes da postagem: a saída é cancelar o pedido (a devolução é concluída junto).
      this.devolucaoAntesPostagem = !!devolucao && devolucao.situacao === 1 && this.temAcao('cancelar');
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
        this.form = { rastreio: '', numero: '', chave: '', observacao: '', justificativa: '', retornos: {} };
        (pedido.itens || []).forEach((item) => {
          // Item de variação excluída só pode ser avaria; os demais o administrador preenche (sem valor padrão).
          this.form.retornos[item.id] = item.idVariacao ? null : 0;
        });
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

    // Marca o body para o CSS de impressão esconder o painel (só o pedido sai no papel); a marca sai quando a impressão termina.
    imprimir() {
      const corpo = this.$window.document.body;
      corpo.classList.add('imprimindo-pedido');
      this.$window.addEventListener('afterprint', () => corpo.classList.remove('imprimindo-pedido'), { once: true });
      this.$window.print();
    }

    temAcao(acao) {
      return this.botoes.some((b) => b.acao === acao);
    }

    // {quantidade_<id do item>: unidades que voltam ao estoque, observacao}; null (com toast) se faltar ou passar da quantidade comprada.
    lerAvaliacao() {
      const dados = {};
      for (const item of this.pedido.itens || []) {
        const voltam = this.form.retornos[item.id];
        if (voltam === null || voltam === undefined || voltam < 0 || voltam > item.quantidade) {
          this.onAviso({ texto: 'Informe de 0 a ' + item.quantidade + ' unidades que voltam ao estoque de ' + item.produto + '.', tipo: 'erro' });
          return null;
        }
        dados['quantidade_' + item.id] = voltam;
      }
      const observacao = String(this.form.observacao || '').trim();
      if (observacao) {
        dados.observacao = observacao;
      }
      return dados;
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
      if (acao === 'avaliar-devolucao') {
        dados = this.lerAvaliacao();
        if (dados === null) {
          return;
        }
      }
      if (acao === 'recusar-devolucao') {
        const justificativa = String(this.form.justificativa || '').trim();
        if (!justificativa) {
          this.onAviso({ texto: 'Informe a justificativa da recusa.', tipo: 'erro' });
          return;
        }
        dados = { observacao: justificativa };
      }
      this.onAcao({ acao: acao, dados: dados });
    }

  }

  angular
    .module('luci.modal-pedido')
    .controller('ModalPedidoController', ModalPedidoController);
})();
