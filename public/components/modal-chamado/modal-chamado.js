(() => {
  'use strict';

  // <app-modal-chamado aberto pedidos="ModelPedido[]" id-pedido="N ou null (pedido já escolhido)" on-fechar on-salvar="fn(dados)"
  // on-aviso="fn(texto, tipo)">: formulário de novo chamado (E58): assunto, categoria, pedido opcional e mensagem. on-salvar devolve a
  // promessa do envio: quem abriu fecha o modal no sucesso (no erro ele continua aberto e o container avisa pelo toast).
  const TAMANHO_ASSUNTO = 150;
  const TAMANHO_TEXTO = 2000;
  const CATEGORIAS = [
    { id: 1, nome: 'Pedido e entrega' },
    { id: 2, nome: 'Troca e devolução' },
    { id: 3, nome: 'Produto' },
    { id: 4, nome: 'Pagamento' },
    { id: 5, nome: 'Outro' }
  ];

  angular
    .module('luci.modal-chamado', ['luci.core', 'luci.modal'])
    .component('appModalChamado', {
      templateUrl: '/public/components/modal-chamado/modal-chamado.html',
      bindings: {
        aberto: '<',
        pedidos: '<',
        idPedido: '<',
        onFechar: '&',
        onSalvar: '&',
        onAviso: '&'
      },
      controller: 'ModalChamadoController'
    });

  class ModalChamadoController {

    // Dependências injetadas pelo Angular.
    static get $inject() {
      return ['$q', 'PedidoService'];
    }

    // Guarda os serviços e inicia o formulário do chamado.
    constructor($q, PedidoService) {
      this.$q = $q;
      this.pedidoService = PedidoService;
      this.categorias = CATEGORIAS;
      this.tamanhoAssunto = TAMANHO_ASSUNTO;
      this.tamanhoTexto = TAMANHO_TEXTO;
      this.form = {};
      this.opcoes = [];
      this.enviando = false;
    }

    // Cada abertura recomeça em branco, com o pedido já escolhido quando veio da página do pedido.
    $onChanges(mudancas) {
      if (mudancas.aberto && this.aberto) {
        this.opcoes = (this.pedidos || []).map((pedido) => ({
          id: pedido.id,
          rotulo: 'Pedido nº ' + pedido.id + ' · ' + this.pedidoService.formatarData(pedido.criadoEm, true).split(' ')[0]
        }));
        const existe = this.opcoes.some((opcao) => opcao.id === this.idPedido);
        this.form = { assunto: '', categoria: this.idPedido ? 2 : null, pedido: existe ? this.idPedido : null, texto: '' };
      }
    }

    // Confere o básico; o servidor valida tudo de novo.
    salvar() {
      if (this.enviando) {
        return;
      }
      const f = this.form;
      if (!(f.assunto || '').trim()) {
        this.onAviso({ texto: 'Informe o assunto.', tipo: 'aviso' });
        return;
      }
      if (!f.categoria) {
        this.onAviso({ texto: 'Escolha uma categoria.', tipo: 'aviso' });
        return;
      }
      if (!(f.texto || '').trim()) {
        this.onAviso({ texto: 'Escreva a sua mensagem.', tipo: 'aviso' });
        return;
      }
      const dados = { assunto: f.assunto.trim(), categoria: f.categoria, texto: f.texto };
      if (f.pedido) {
        dados.id_pedido = f.pedido;
      }
      this.enviando = true;
      this.$q.when(this.onSalvar({ dados: dados }))
        .catch(angular.noop)
        .finally(() => {
          this.enviando = false;
        });
    }

  }

  angular
    .module('luci.modal-chamado')
    .controller('ModalChamadoController', ModalChamadoController);
})();
