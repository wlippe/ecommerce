(() => {
  'use strict';

  // <app-pedidos>: telas /conta/pedidos (lista) e /conta/pedido?id=N (detalhe) do cliente logado. O caminho escolhe a tela;
  // ?criado=1 (vindo do checkout) vira o toast de sucesso. Copia a chave PIX que o detalhe pede e avisa pelo toast. Guarda o modal
  // do arrependimento ("Desistir da compra"): confirmado, registra a desistência e mostra o recibo com o protocolo.
  angular
    .module('luci.pedidos', ['luci.core', 'luci.navbar', 'luci.footer', 'luci.toast', 'luci.pedido-lista', 'luci.pedido-detalhe', 'luci.modal-arrependimento'])
    .component('appPedidos', {
      templateUrl: '/public/components/pedidos/pedidos.html',
      controller: 'PedidosController'
    });

  class PedidosController {

    static get $inject() {
      return ['$q', '$window', 'ApiService', 'SacolaService', 'PedidoService', 'LOJA'];
    }

    constructor($q, $window, ApiService, SacolaService, PedidoService, LOJA) {
      this.$q = $q;
      this.$window = $window;
      this.api = ApiService;
      this.sacolaService = SacolaService;
      this.pedidoService = PedidoService;
      this.loja = LOJA;
      this.carregando = true;
      this.pagina = 'lista';
      this.pedidos = [];
      this.pedido = null;
      this.quantidadeSacola = 0;
      this.notificacao = null;
      this.modalArrependimento = false;
    }

    $onInit() {
      const local = this.$window.location;
      const parametros = new URLSearchParams(local.search);
      this.pagina = local.pathname === '/conta/pedido' ? 'detalhe' : 'lista';

      this.sacolaService.listar().then((itens) => {
        this.quantidadeSacola = this.sacolaService.contar(itens);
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

    abrirArrependimento() {
      this.modalArrependimento = true;
    }

    fecharArrependimento() {
      this.modalArrependimento = false;
    }

    // Devolve a promessa para o modal mostrar "Enviando…"; no erro o modal continua aberto e o toast avisa.
    desistir(motivo) {
      return this.pedidoService.arrepender(this.pedido.id, motivo)
        .then((pedido) => {
          this.pedido = pedido;
          this.modalArrependimento = false;
          this.avisar('Desistência registrada. Protocolo ' + pedido.devolucao.protocolo + '.', 'sucesso');
        })
        .catch((resposta) => {
          this.avisar(this.api.mensagemErro(resposta), 'erro');
          return this.$q.reject(resposta);
        });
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
