(() => {
  'use strict';

  // <app-pedidos>: telas /conta/pedidos (lista) e /conta/pedido?id=N (detalhe) do cliente logado. O caminho escolhe a tela;
  // ?criado=1 (vindo do checkout) vira o toast de sucesso. Copia a chave PIX que o detalhe pede e avisa pelo toast.
  angular
    .module('luci.pedidos', ['luci.core', 'luci.navbar', 'luci.footer', 'luci.toast', 'luci.pedido-lista', 'luci.pedido-detalhe'])
    .component('appPedidos', {
      templateUrl: '/public/components/pedidos/pedidos.html',
      controller: 'PedidosController'
    });

  class PedidosController {

    static get $inject() {
      return ['$window', 'ApiService', 'CarrinhoService', 'PedidoService', 'LOJA'];
    }

    constructor($window, ApiService, CarrinhoService, PedidoService, LOJA) {
      this.$window = $window;
      this.api = ApiService;
      this.carrinhoService = CarrinhoService;
      this.pedidoService = PedidoService;
      this.loja = LOJA;
      this.carregando = true;
      this.pagina = 'lista';
      this.pedidos = [];
      this.pedido = null;
      this.quantidadeCarrinho = 0;
      this.notificacao = null;
    }

    $onInit() {
      const local = this.$window.location;
      const parametros = new URLSearchParams(local.search);
      this.pagina = local.pathname === '/conta/pedido' ? 'detalhe' : 'lista';

      this.carrinhoService.listar().then((itens) => {
        this.quantidadeCarrinho = this.carrinhoService.contar(itens);
      }).catch(angular.noop);

      if (this.pagina === 'lista') {
        this.$window.document.title = 'Meus pedidos · ' + this.loja.nome;
        this.pedidoService.listar()
          .then((pedidos) => {
            this.pedidos = pedidos;
          })
          .catch((resposta) => this.avisar(this.api.mensagemErro(resposta), 'erro'))
          .finally(() => {
            this.carregando = false;
          });
        return;
      }

      const id = parametros.get('id') || '';
      if (parametros.get('criado') === '1') {
        this.avisar('Pedido realizado!', 'sucesso');
      }
      this.$window.document.title = 'Pedido #' + id + ' · ' + this.loja.nome;
      if (!/^\d+$/.test(id)) {
        this.carregando = false;
        return;
      }
      this.pedidoService.detalhe(id)
        .then((pedido) => {
          this.pedido = pedido;
        })
        .catch((resposta) => {
          if (!resposta || resposta.status !== 404) {
            this.avisar(this.api.mensagemErro(resposta), 'erro');
          }
        })
        .finally(() => {
          this.carregando = false;
        });
    }

    // tipo: 'sucesso' ou 'erro' (cor do toast).
    avisar(texto, tipo) {
      this.notificacao = { tipo: tipo || 'erro', texto: texto };
    }

    copiar(texto) {
      this.pedidoService.copiar(texto)
        .then(() => this.avisar('Chave PIX copiada.', 'sucesso'))
        .catch(() => this.avisar('Não foi possível copiar. Selecione a chave e copie manualmente.', 'erro'));
    }

  }

  angular
    .module('luci.pedidos')
    .controller('PedidosController', PedidosController);
})();
