(() => {
  'use strict';

  // <app-historico-pagamentos ativa="secao === 'pagamentos'" on-abrir-pedido="fn(id)" on-aviso="fn(texto, tipo)">: card "Histórico de
  // transações" da seção Pagamentos (E24), com estado e carga próprios (convenção "Seção com estado próprio"): lista paginada,
  // buscada, filtrada por situação e ordenada no servidor; recarrega ao abrir a seção. O olho pede ao container para abrir o pedido.
  // Para esconder a funcionalidade: tirar a tag da secao-pagamentos.html (e a rota GET /api/pagamentos).
  const COLUNAS = [
    { campo: 'idPedido', rotulo: 'Pedido' },
    { campo: 'comprador', rotulo: 'Comprador' },
    { campo: 'valor', rotulo: 'Valor' },
    { campo: 'situacao', rotulo: 'Situação' },
    { campo: 'criadoEm', rotulo: 'Criada' },
    { campo: 'atualizadoEm', rotulo: 'Atualizada' }
  ];
  const ATRASO_BUSCA = 400;

  angular
    .module('luci.historico-pagamentos', ['luci.core', 'luci.status'])
    .component('appHistoricoPagamentos', {
      templateUrl: '/public/components/historico-pagamentos/historico-pagamentos.html',
      bindings: {
        ativa: '<',
        onAbrirPedido: '&',
        onAviso: '&'
      },
      controller: 'HistoricoPagamentosController'
    });

  class HistoricoPagamentosController {

    // Dependências injetadas pelo Angular.
    static get $inject() {
      return ['ApiService', 'EstoqueService', 'PagamentoService', 'PAINEL_CONFIG'];
    }

    // Guarda os serviços e o estado da lista paginada.
    constructor(ApiService, EstoqueService, PagamentoService, PAINEL_CONFIG) {
      this.api = ApiService;
      this.estoqueService = EstoqueService;
      this.pagamentoService = PagamentoService;
      this.porPagina = PAINEL_CONFIG.porPagina;
      this.colunas = COLUNAS;
      this.filtros = PagamentoService.filtrosHistorico;
      this.atrasoBusca = ATRASO_BUSCA;
      this.situacao = '';
      this.filtro = { termo: '' };
      this.ordem = null;
      this.pagina = 1;
      this.totalPaginas = 1;
      this.linhas = [];
      this.carregando = false;
      this.requisicao = 0;
    }

    // Carrega a lista toda vez que a seção é aberta.
    $onChanges(mudancas) {
      if (mudancas.ativa && this.ativa) {
        this.carregar();
      }
    }

    // Aplica a busca e volta para a primeira página.
    filtrar(filtro) {
      this.filtro = filtro;
      this.pagina = 1;
      this.carregar();
    }

    // Aplica o filtro de situação e volta para a primeira página.
    mudarSituacao() {
      this.pagina = 1;
      this.carregar();
    }

    // Alterna a ordem pela coluna e volta para a primeira página.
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

    // Ícone do cabeçalho conforme a ordem da coluna.
    iconeOrdem(campo) {
      return this.estoqueService.iconeOrdem(this.ordem, campo);
    }

    // Valor de aria-sort da coluna.
    ariaOrdem(campo) {
      return this.estoqueService.ariaOrdem(this.ordem, campo);
    }

    // Só a última consulta vale; se a página passou do fim, pede a última.
    carregar() {
      const numero = ++this.requisicao;
      this.carregando = true;
      return this.pagamentoService.listarHistorico({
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
        this.linhas = resultado.itens.map((t) => Object.assign({}, t, {
          situacaoInfo: this.pagamentoService.situacaoHistorico(t.situacao),
          criado: this.pagamentoService.formatarData(t.criadoEm),
          atualizado: this.pagamentoService.formatarData(t.atualizadoEm)
        }));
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

  }

  angular
    .module('luci.historico-pagamentos')
    .controller('HistoricoPagamentosController', HistoricoPagamentosController);
})();
