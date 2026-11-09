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

    static get $inject() {
      return ['$window', 'ApiService', 'SacolaService', 'PaginaService', 'PedidoService', 'LOJA'];
    }

    constructor($window, ApiService, SacolaService, PaginaService, PedidoService, LOJA) {
      this.$window = $window;
      this.api = ApiService;
      this.sacolaService = SacolaService;
      this.paginaService = PaginaService;
      this.pedidoService = PedidoService;
      this.loja = LOJA;
      this.links = PaginaService.paginas.filter((link) => LOJA.paginas.indexOf(link.slug) > -1);
      this.slug = '';
      this.pagina = null;
      this.blocos = [];
      this.atualizadoEm = '';
      this.carregando = true;
      this.falhou = false;
      this.notificacao = null;
      this.quantidadeSacola = 0;
      this.whatsapp = '';
    }

    $onInit() {
      const caminho = this.$window.location.pathname.replace(/\/+$/, '');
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

      this.sacolaService.listar().then((itens) => {
        this.quantidadeSacola = this.sacolaService.contar(itens);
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

    // tipo: 'sucesso' ou 'erro' (cor do toast).
    avisar(texto, tipo) {
      this.notificacao = { tipo: tipo || 'erro', texto: texto };
    }

  }

  angular
    .module('luci.paginas')
    .controller('PaginasController', PaginasController);
})();
