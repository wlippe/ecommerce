(() => {
  'use strict';

  // <app-alertas-pedidos ativa on-abrir="fn(id)" on-ir="fn(secao)" on-aviso="fn(texto, tipo)">: cards da Visão geral com os pedidos
  // pagos parados (mais de 2 dias úteis sem postagem) e os estornos pendentes. Estado e carga próprios: recarrega ao abrir a
  // seção; cada linha abre o pedido (on-abrir).
  const EXIBIDOS = 5;

  angular
    .module('luci.alertas-pedidos', ['luci.core', 'luci.card-painel', 'luci.status'])
    .component('appAlertasPedidos', {
      templateUrl: '/public/components/alertas-pedidos/alertas-pedidos.html',
      bindings: {
        ativa: '<',
        onAbrir: '&',
        onIr: '&',
        onAviso: '&'
      },
      controller: 'AlertasPedidosController'
    });

  class AlertasPedidosController {

    // Serviços injetados no controller.
    static get $inject() {
      return ['$q', 'ApiService', 'PedidoService'];
    }

    // Começa sem pedidos parados nem estornos carregados.
    constructor($q, ApiService, PedidoService) {
      this.$q = $q;
      this.api = ApiService;
      this.pedidoService = PedidoService;
      this.parados = { total: 0, itens: [] };
      this.estornos = { total: 0, itens: [] };
      this.requisicao = 0;
    }

    // Recarrega os alertas ao abrir a seção.
    $onChanges(mudancas) {
      if (mudancas.ativa && this.ativa) {
        this.carregar();
      }
    }

    // Só a última carga vale (resposta antiga que chega depois é descartada).
    carregar() {
      const numero = ++this.requisicao;
      return this.$q.all([this.pedidoService.listarParados(), this.pedidoService.listarEstornosPendentes()])
        .then((respostas) => {
          if (numero !== this.requisicao) {
            return;
          }
          this.parados = this.montar(respostas[0]);
          this.estornos = this.montar(respostas[1]);
        })
        .catch((resposta) => {
          if (numero === this.requisicao && (!resposta || resposta.status !== 401)) {
            this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
          }
        });
    }

    // Limita a lista a EXIBIDOS linhas, guarda o total e formata a data de pagamento.
    montar(lista) {
      lista = lista || [];
      return {
        total: lista.length,
        itens: lista.slice(0, EXIBIDOS).map((p) => Object.assign({}, p, {
          pagoEm: this.pedidoService.formatarData(p.pagoEm, true)
        }))
      };
    }

  }

  angular
    .module('luci.alertas-pedidos')
    .controller('AlertasPedidosController', AlertasPedidosController);
})();
