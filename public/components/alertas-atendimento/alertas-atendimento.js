(() => {
  'use strict';

  // <app-alertas-atendimento ativa on-abrir="fn(id)" on-ir="fn(secao)" on-aviso="fn(texto, tipo)">: card da Visão geral com os chamados
  // aguardando a loja que venceram ou vencem em até 1 dia (E58; só para quem tem a área "atendimento": `ativa` já vem false sem ela).
  // Estado e carga próprios: recarrega ao abrir a seção; cada linha abre o chamado na seção (on-abrir).
  const EXIBIDOS = 5;

  angular
    .module('luci.alertas-atendimento', ['luci.core', 'luci.card-painel', 'luci.status'])
    .component('appAlertasAtendimento', {
      templateUrl: '/public/components/alertas-atendimento/alertas-atendimento.html',
      bindings: {
        ativa: '<',
        onAbrir: '&',
        onIr: '&',
        onAviso: '&'
      },
      controller: 'AlertasAtendimentoController'
    });

  class AlertasAtendimentoController {

    // Serviços injetados no controller.
    static get $inject() {
      return ['ApiService', 'ClienteService'];
    }

    // Começa sem chamados urgentes carregados.
    constructor(ApiService, ClienteService) {
      this.api = ApiService;
      this.clienteService = ClienteService;
      this.urgentes = { total: 0, itens: [] };
      this.requisicao = 0;
    }

    // Recarrega os chamados ao abrir a seção.
    $onChanges(mudancas) {
      if (mudancas.ativa && this.ativa) {
        this.carregar();
      }
    }

    // Só a última carga vale (resposta antiga que chega depois é descartada).
    carregar() {
      const numero = ++this.requisicao;
      return this.clienteService.listarChamadosUrgentes()
        .then((lista) => {
          if (numero !== this.requisicao) {
            return;
          }
          this.urgentes = {
            total: lista.length,
            itens: lista.slice(0, EXIBIDOS).map((c) => Object.assign({}, c, {
              textoPrazo: this.clienteService.textoPrazo(c),
              vencido: c.vencido
            }))
          };
        })
        .catch((resposta) => {
          if (numero === this.requisicao && (!resposta || resposta.status !== 401)) {
            this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
          }
        });
    }

  }

  angular
    .module('luci.alertas-atendimento')
    .controller('AlertasAtendimentoController', AlertasAtendimentoController);
})();
