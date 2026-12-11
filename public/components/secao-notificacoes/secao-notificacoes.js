(() => {
  'use strict';

  // <app-secao-notificacoes ativa="secao === 'emails'" on-aviso="fn(texto, tipo)">: seção com estado e carga próprios (convenção
  // das seções novas do painel). Lista paginada, buscada e ordenada no servidor; recarrega ao abrir a seção. O toast é do container.
  const COLUNAS = [
    { campo: 'criadoEm', rotulo: 'Data' },
    { campo: 'idPedido', rotulo: 'Pedido' },
    { campo: 'eventoTexto', rotulo: 'E-mail' },
    { campo: 'email', rotulo: 'Destino' },
    { campo: 'situacao', rotulo: 'Situação' },
    { campo: 'tentativas', rotulo: 'Tentativas' }
  ];

  const FILTROS = [
    { valor: 'abertas', rotulo: 'Falhas e pendentes' },
    { valor: 'enviadas', rotulo: 'Enviados' },
    { valor: 'todas', rotulo: 'Todos' }
  ];

  const ATRASO_BUSCA = 400;

  angular
    .module('luci.secao-notificacoes', ['luci.core', 'luci.status'])
    .component('appSecaoNotificacoes', {
      templateUrl: '/public/components/secao-notificacoes/secao-notificacoes.html',
      bindings: {
        ativa: '<',
        onAviso: '&'
      },
      controller: 'SecaoNotificacoesController'
    });

  class SecaoNotificacoesController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['ApiService', 'EstoqueService', 'NotificacaoService', 'PAINEL_CONFIG'];
    }

    // Guarda os serviços e inicia filtros, ordem e paginação da lista de e-mails.
    constructor(ApiService, EstoqueService, NotificacaoService, PAINEL_CONFIG) {
      this.api = ApiService;
      this.estoqueService = EstoqueService;
      this.notificacaoService = NotificacaoService;
      this.porPagina = PAINEL_CONFIG.porPagina;
      this.colunas = COLUNAS;
      this.filtros = FILTROS;
      this.atrasoBusca = ATRASO_BUSCA;
      this.situacao = 'abertas';
      this.filtro = { termo: '' };
      this.ordem = null;
      this.pagina = 1;
      this.totalPaginas = 1;
      this.total = 0;
      this.linhas = [];
      this.carregando = false;
      this.reenviando = null;
      this.requisicao = 0;
    }

    // Carrega a lista quando a seção passa a ficar ativa.
    $onChanges(mudancas) {
      if (mudancas.ativa && this.ativa) {
        this.carregar();
      }
    }

    // Guarda o termo da busca e volta para a primeira página.
    filtrar(filtro) {
      this.filtro = filtro;
      this.pagina = 1;
      this.carregar();
    }

    // Recarrega a lista a partir da primeira página ao trocar a situação filtrada.
    mudarSituacao() {
      this.pagina = 1;
      this.carregar();
    }

    // Alterna a ordenação pela coluna e volta para a primeira página.
    ordenarPor(campo) {
      this.ordem = this.estoqueService.alternarOrdem(this.ordem, campo);
      this.pagina = 1;
      this.carregar();
    }

    // Vai para a página pedida.
    irParaPagina(pagina) {
      this.pagina = pagina;
      this.carregar();
    }

    // Ícone do cabeçalho conforme o sentido da ordenação da coluna.
    iconeOrdem(campo) {
      return this.estoqueService.iconeOrdem(this.ordem, campo);
    }

    // Valor de aria-sort do cabeçalho da coluna.
    ariaOrdem(campo) {
      return this.estoqueService.ariaOrdem(this.ordem, campo);
    }

    // Só a última consulta vale: a resposta de uma consulta antiga que chega depois é descartada. Se a página pedida passou
    // do fim (ex.: a lista encolheu), pede a última.
    carregar() {
      const numero = ++this.requisicao;
      this.carregando = true;
      return this.notificacaoService.listarPagina({
        situacao: this.situacao,
        pagina: this.pagina,
        por_pagina: this.porPagina,
        busca: this.filtro.termo,
        ordem: this.ordem ? this.ordem.campo : null,
        direcao: this.ordem ? (this.ordem.crescente ? 'asc' : 'desc') : null
      }).then((resultado) => {
        if (numero !== this.requisicao) {
          return null;
        }
        const totalPaginas = Math.max(1, Math.ceil(resultado.meta.total / (resultado.meta.porPagina || this.porPagina)));
        if (this.pagina > totalPaginas) {
          this.pagina = totalPaginas;
          return this.carregar();
        }
        this.linhas = resultado.itens.map((n) => Object.assign({}, n, {
          data: this.notificacaoService.formatarData(n.criadoEm),
          situacaoInfo: this.notificacaoService.situacao(n),
          reenviavel: this.notificacaoService.isReenviavel(n)
        }));
        this.total = resultado.meta.total;
        this.totalPaginas = totalPaginas;
        this.carregando = false;
        return null;
      }).catch((resposta) => {
        if (numero !== this.requisicao) {
          return;
        }
        this.carregando = false;
        if (!resposta || resposta.status !== 401) {
          this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
        }
      });
    }

    // Uma linha por vez; sucesso ou falha, a página é recarregada (o reenvio muda a situação e as tentativas de qualquer jeito).
    reenviar(notificacao) {
      if (this.reenviando) {
        return;
      }
      this.reenviando = notificacao.id;
      this.notificacaoService.reenviar(notificacao)
        .then(() => this.onAviso({ texto: 'E-mail reenviado.', tipo: 'sucesso' }))
        .catch((resposta) => {
          if (!resposta || resposta.status !== 401) {
            this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
          }
        })
        .finally(() => {
          this.reenviando = null;
          this.carregar();
        });
    }

  }

  angular
    .module('luci.secao-notificacoes')
    .controller('SecaoNotificacoesController', SecaoNotificacoesController);
})();
