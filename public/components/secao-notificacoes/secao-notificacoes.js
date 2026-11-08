(() => {
  'use strict';

  // <app-secao-notificacoes notificacoes="..." situacao="'abertas'" on-situacao="fn(situacao)" on-reenviar="fn(notificacao)">:
  // tabela dos e-mails dos pedidos (busca, ordenação e paginação) com o filtro de situação e o botão de reenviar. O container
  // carrega a lista e faz o reenvio (devolve a promessa); o toast é dele.
  const COLUNAS = [
    { campo: 'criadoEm', rotulo: 'Data', valor: (n) => n.criadoEm },
    { campo: 'idPedido', rotulo: 'Pedido', valor: (n) => n.idPedido },
    { campo: 'eventoTexto', rotulo: 'E-mail', valor: (n) => n.eventoTexto },
    { campo: 'email', rotulo: 'Destino', valor: (n) => n.email },
    { campo: 'situacao', rotulo: 'Situação', valor: (n) => n.situacao },
    { campo: 'tentativas', rotulo: 'Tentativas', valor: (n) => n.tentativas }
  ];

  const FILTROS = [
    { valor: 'abertas', rotulo: 'Falhas e pendentes' },
    { valor: 'enviadas', rotulo: 'Enviados' },
    { valor: 'todas', rotulo: 'Todos' }
  ];

  angular
    .module('luci.secao-notificacoes', ['luci.core', 'luci.status'])
    .component('appSecaoNotificacoes', {
      templateUrl: '/public/components/secao-notificacoes/secao-notificacoes.html',
      bindings: {
        notificacoes: '<',
        situacao: '<',
        onSituacao: '&',
        onReenviar: '&'
      },
      controller: 'SecaoNotificacoesController'
    });

  class SecaoNotificacoesController {

    static get $inject() {
      return ['$q', 'EstoqueService', 'NotificacaoService', 'PAINEL_CONFIG'];
    }

    constructor($q, EstoqueService, NotificacaoService, PAINEL_CONFIG) {
      this.$q = $q;
      this.estoqueService = EstoqueService;
      this.notificacaoService = NotificacaoService;
      this.porPagina = PAINEL_CONFIG.porPagina;
      this.colunas = COLUNAS;
      this.filtros = FILTROS;
      this.filtro = { termo: '' };
      this.ordem = null;
      this.pagina = 1;
      this.totalPaginas = 1;
      this.lista = [];
      this.linhas = [];
      this.reenviando = null;
    }

    $onChanges(mudancas) {
      if (mudancas.notificacoes) {
        this.lista = (this.notificacoes || []).map((n) => Object.assign({}, n, {
          data: this.notificacaoService.formatarData(n.criadoEm),
          situacaoInfo: this.notificacaoService.situacao(n),
          reenviavel: this.notificacaoService.isReenviavel(n),
          busca: [n.email, n.eventoTexto, n.idPedido].join(' ')
        }));
        this.aplicar();
      }
    }

    filtrar(filtro) {
      this.filtro = filtro;
      this.pagina = 1;
      this.aplicar();
    }

    mudarSituacao() {
      this.pagina = 1;
      this.onSituacao({ situacao: this.situacao });
    }

    ordenarPor(campo) {
      this.ordem = this.estoqueService.alternarOrdem(this.ordem, campo);
      this.pagina = 1;
      this.aplicar();
    }

    irParaPagina(pagina) {
      this.pagina = pagina;
      this.aplicar();
    }

    iconeOrdem(campo) {
      return this.estoqueService.iconeOrdem(this.ordem, campo);
    }

    ariaOrdem(campo) {
      return this.estoqueService.ariaOrdem(this.ordem, campo);
    }

    aplicar() {
      let lista = this.estoqueService.filtrar(this.lista, this.filtro, 'busca');
      if (this.ordem) {
        const coluna = COLUNAS.find((c) => c.campo === this.ordem.campo);
        lista = this.estoqueService.ordenar(lista, coluna.valor, this.ordem.crescente);
      }
      const resultado = this.estoqueService.paginar(lista, this.pagina, this.porPagina);
      this.linhas = resultado.itens;
      this.pagina = resultado.pagina;
      this.totalPaginas = resultado.totalPaginas;
    }

    // Uma linha por vez: o botão fica desligado até o container responder (sucesso ou erro, ambos com toast).
    reenviar(notificacao) {
      if (this.reenviando) {
        return;
      }
      this.reenviando = notificacao.id;
      this.$q.when(this.onReenviar({ notificacao: notificacao }))
        .catch(angular.noop)
        .finally(() => {
          this.reenviando = null;
        });
    }

  }

  angular
    .module('luci.secao-notificacoes')
    .controller('SecaoNotificacoesController', SecaoNotificacoesController);
})();
