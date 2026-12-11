(() => {
  'use strict';

  // <app-secao-paginas ativa="secao === 'paginas'" on-aviso="fn(texto, tipo)">: seção com estado e carga próprios (convenção das
  // seções novas do painel). Lista fixa das páginas institucionais (título, versão e data); o lápis abre o modal de edição, que
  // grava o texto e sobe a versão. O interruptor geral (loja) e o de cada linha gravam na hora, com toast. Recarrega ao abrir a seção e
  // depois de cada gravação. O toast é do container.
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

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$q', 'ApiService', 'PaginaService', 'PedidoService', 'LojaService'];
    }

    // Guarda os serviços e inicia o estado da lista de páginas.
    constructor($q, ApiService, PaginaService, PedidoService, LojaService) {
      this.$q = $q;
      this.lojaService = LojaService;
      this.geral = null;
      this.gravando = false;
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

    // Carrega a lista quando a seção passa a ficar ativa.
    $onChanges(mudancas) {
      if (mudancas.ativa && this.ativa) {
        this.carregar();
      }
    }

    // Só a última consulta vale (resposta antiga que chega depois é descartada).
    carregar() {
      const numero = ++this.requisicao;
      this.carregando = true;
      return this.$q.all([this.paginaService.listarTodas(), this.lojaService.obterCompleta()])
        .then((respostas) => {
          if (numero !== this.requisicao) {
            return;
          }
          const paginas = respostas[0];
          this.geral = respostas[1].paginas === true;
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

    // Liga ou desliga todas as páginas (loja.paginas); as ligadas continuam ligadas quando o geral volta.
    alternarGeral() {
      if (this.gravando || this.geral === null) {
        return;
      }
      const ativo = !this.geral;
      this.gravando = true;
      this.lojaService.salvarPaginas(ativo)
        .then(() => {
          this.geral = ativo;
          this.onAviso({ texto: ativo ? 'Páginas da loja ativadas.' : 'Páginas da loja desativadas.', tipo: 'sucesso' });
        })
        .catch((resposta) => this.avisarErro(resposta))
        .finally(() => {
          this.gravando = false;
        });
    }

    // Liga ou desliga a página da linha; em erro o interruptor volta ao que estava (a lista só muda no sucesso).
    alternar(pagina) {
      if (this.gravando) {
        return;
      }
      const ativo = !pagina.ativo;
      this.gravando = true;
      this.paginaService.ativar(pagina, ativo)
        .then((salva) => {
          this.linhas = this.linhas.map((linha) => {
            if (linha.id === salva.id) {
              return Object.assign({}, linha, { ativo: salva.ativo });
            }
            return linha;
          });
          this.onAviso({ texto: ativo ? 'Página ativada.' : 'Página desativada.', tipo: 'sucesso' });
        })
        .catch((resposta) => this.avisarErro(resposta))
        .finally(() => {
          this.gravando = false;
        });
    }

    // Mostra o erro da API no toast, exceto o 401 (a sessão expirou e o login assume).
    avisarErro(resposta) {
      if (!resposta || resposta.status !== 401) {
        this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
      }
    }

    // Edita o próprio registro da linha (o modal recebe uma cópia nova a cada abertura).
    editar(pagina) {
      this.paginaAberta = Object.assign({}, pagina);
      this.modalAberto = true;
    }

    // Fecha o modal.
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
