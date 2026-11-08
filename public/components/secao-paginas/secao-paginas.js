(() => {
  'use strict';

  // <app-secao-paginas ativa="secao === 'paginas'" on-aviso="fn(texto, tipo)">: seção com estado e carga próprios (convenção das
  // seções novas do painel). Lista fixa das páginas institucionais (título, versão e data); o lápis abre o modal de edição, que
  // grava o texto e sobe a versão. Recarrega ao abrir a seção e depois de cada gravação. O toast é do container.
  const STATUS_CONFLITO = 409;

  angular
    .module('luci.secao-paginas', ['luci.core', 'luci.modal-pagina'])
    .component('appSecaoPaginas', {
      templateUrl: '/public/components/secao-paginas/secao-paginas.html',
      bindings: {
        ativa: '<',
        onAviso: '&'
      },
      controller: 'SecaoPaginasController'
    });

  class SecaoPaginasController {

    static get $inject() {
      return ['ApiService', 'PaginaService', 'PedidoService'];
    }

    constructor(ApiService, PaginaService, PedidoService) {
      this.api = ApiService;
      this.paginaService = PaginaService;
      this.pedidoService = PedidoService;
      this.linhas = [];
      this.carregando = false;
      this.modalAberto = false;
      this.paginaAberta = null;
      this.salvando = false;
      this.requisicao = 0;
    }

    $onChanges(mudancas) {
      if (mudancas.ativa && this.ativa) {
        this.carregar();
      }
    }

    // Só a última consulta vale (resposta antiga que chega depois é descartada).
    carregar() {
      const numero = ++this.requisicao;
      this.carregando = true;
      return this.paginaService.listar()
        .then((paginas) => {
          if (numero !== this.requisicao) {
            return;
          }
          this.linhas = (paginas || []).map((pagina) => Object.assign({}, pagina, {
            data: this.pedidoService.formatarData(pagina.atualizadoEm, true),
            caminho: '/' + pagina.slug
          }));
          this.carregando = false;
        })
        .catch((resposta) => {
          if (numero !== this.requisicao) {
            return;
          }
          this.carregando = false;
          if (!resposta || resposta.status !== 401) {
            this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
          }
        });
    }

    // Edita o próprio registro da linha (o modal recebe uma cópia nova a cada abertura).
    editar(pagina) {
      this.paginaAberta = Object.assign({}, pagina);
      this.modalAberto = true;
    }

    fechar() {
      this.modalAberto = false;
    }

    // Em erro o toast avisa e o modal continua aberto; se outra pessoa gravou antes (409), a lista é recarregada para o lápis
    // abrir a versão nova.
    salvar(pagina) {
      if (this.salvando) {
        return;
      }
      this.salvando = true;
      this.paginaService.salvar(pagina)
        .then(() => {
          this.modalAberto = false;
          this.onAviso({ texto: 'Página salva.', tipo: 'sucesso' });
          return this.carregar();
        })
        .catch((resposta) => {
          if (resposta && resposta.status === STATUS_CONFLITO) {
            this.carregar();
          }
          if (!resposta || resposta.status !== 401) {
            this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
          }
        })
        .finally(() => {
          this.salvando = false;
        });
    }

  }

  angular
    .module('luci.secao-paginas')
    .controller('SecaoPaginasController', SecaoPaginasController);
})();
