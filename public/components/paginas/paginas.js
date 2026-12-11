(() => {
  'use strict';

  // <app-paginas>: telas institucionais da loja (/termos, /privacidade, /trocas, /entrega e /contato). O caminho escolhe a
  // página; o texto vem de GET /api/paginas e é exibido só por interpolação (texto puro, nunca HTML). A de contato mostra também
  // os dados de contato da loja e o WhatsApp.
  const MENSAGEM_ERRO = 'Não foi possível carregar a página. Tente novamente em instantes.';

  angular
    .module('luci.paginas', ['luci.core', 'luci.navbar', 'luci.footer', 'luci.toast'])
    .component('appPaginas', {
      templateUrl: '/public/components/paginas/paginas.html',
      controller: 'PaginasController'
    });

  class PaginasController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$window', 'ApiService', 'CarrinhoService', 'PaginaService', 'PedidoService', 'LOJA'];
    }

    // Guarda os serviços e começa em carregamento, sem página nem perguntas.
    constructor($window, ApiService, CarrinhoService, PaginaService, PedidoService, LOJA) {
      this.$window = $window;
      this.api = ApiService;
      this.carrinhoService = CarrinhoService;
      this.paginaService = PaginaService;
      this.pedidoService = PedidoService;
      this.loja = LOJA;
      this.links = PaginaService.paginas.filter((link) => LOJA.paginas.indexOf(link.slug) > -1);
      this.slug = '';
      this.pagina = null;
      this.blocos = [];
      this.perguntas = [];
      this.aberta = null;
      this.atualizadoEm = '';
      this.carregando = true;
      this.falhou = false;
      this.notificacao = null;
      this.quantidadeCarrinho = 0;
      this.whatsapp = '';
    }

    // Escolhe a página (ou as perguntas) pelo caminho e carrega o texto, o carrinho e o título.
    $onInit() {
      const caminho = this.$window.location.pathname.replace(/\/+$/, '');
      if (caminho === this.paginaService.linkPerguntas.caminho) {
        this.iniciarPerguntas();
        return;
      }
      this.mostrarLinkPerguntas();
      const atual = this.links.find((link) => link.caminho === caminho) || this.links[0];
      if (!atual) {
        this.carregando = false;
        this.falhou = true;
        return;
      }
      this.slug = atual.slug;
      this.$window.document.title = atual.rotulo + ' · ' + this.loja.nome;
      if (this.loja.whatsapp) {
        this.whatsapp = 'https://wa.me/' + this.loja.whatsapp;
      }

      this.carrinhoService.listar().then((itens) => {
        this.quantidadeCarrinho = this.carrinhoService.contar(itens);
      }).catch(angular.noop);

      this.paginaService.obter(this.slug)
        .then((pagina) => {
          this.pagina = pagina;
          this.blocos = this.paginaService.blocos(pagina.conteudo);
          this.atualizadoEm = this.pedidoService.formatarData(pagina.atualizadoEm, true).slice(0, 10);
        })
        .catch(() => {
          this.falhou = true;
          this.avisar(MENSAGEM_ERRO, 'erro');
        })
        .finally(() => {
          this.carregando = false;
        });
    }

    // Perguntas frequentes (E43): a tela é a lista em acordeão, uma aberta por vez; a resposta é texto puro em blocos.
    iniciarPerguntas() {
      this.links = this.links.concat([this.paginaService.linkPerguntas]);
      this.slug = this.paginaService.linkPerguntas.slug;
      this.$window.document.title = this.paginaService.linkPerguntas.rotulo + ' · ' + this.loja.nome;
      this.carrinhoService.listar().then((itens) => {
        this.quantidadeCarrinho = this.carrinhoService.contar(itens);
      }).catch(angular.noop);
      this.paginaService.listarPerguntas()
        .then((perguntas) => {
          this.perguntas = perguntas.map((pergunta) => Object.assign({}, pergunta, { blocos: this.paginaService.blocos(pergunta.resposta) }));
          this.falhou = this.perguntas.length === 0;
        })
        .catch(() => {
          this.falhou = true;
          this.avisar(MENSAGEM_ERRO, 'erro');
        })
        .finally(() => {
          this.carregando = false;
        });
    }

    // Nas outras páginas, o link de perguntas entra no menu só se houver pergunta ativa.
    mostrarLinkPerguntas() {
      if (!this.loja.temFuncionalidade('perguntas')) {
        return;
      }
      this.paginaService.listarPerguntas()
        .then((perguntas) => {
          if (perguntas.length) {
            this.links = this.links.concat([this.paginaService.linkPerguntas]);
          }
        })
        .catch(angular.noop);
    }

    // Abre a pergunta clicada ou fecha se já estava aberta.
    alternar(pergunta) {
      if (this.aberta === pergunta.id) {
        this.aberta = null;
      } else {
        this.aberta = pergunta.id;
      }
    }

    // tipo: 'sucesso' ou 'erro' (cor do toast).
    avisar(texto, tipo) {
      this.notificacao = { tipo: tipo || 'erro', texto: texto };
    }

  }

  angular
    .module('luci.paginas')
    .controller('PaginasController', PaginasController);
})();
