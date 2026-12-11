(() => {
  'use strict';

  // <app-favorito id-produto="N" on-aviso="fn(texto, tipo)">: coração de favoritar (E51), reutilizado no card e na página do produto.
  // O estado vem do FavoritoService (lista lida uma vez por tela). Visitante vai para /conta/entrar?voltar=<página>. Clicar não
  // abre o link do card em volta. O resultado ou o erro sobem por on-aviso, para o toast do container.
  angular
    .module('luci.favorito', ['luci.core'])
    .component('appFavorito', {
      templateUrl: '/public/components/favorito/favorito.html',
      bindings: {
        idProduto: '<',
        onAviso: '&'
      },
      controller: 'FavoritoController'
    });

  class FavoritoController {

    // Dependências injetadas pelo Angular.
    static get $inject() {
      return ['$window', 'ApiService', 'ClienteService', 'FavoritoService'];
    }

    // Guarda os serviços e o estado de envio do clique.
    constructor($window, ApiService, ClienteService, FavoritoService) {
      this.$window = $window;
      this.api = ApiService;
      this.clienteService = ClienteService;
      this.favoritoService = FavoritoService;
      this.enviando = false;
    }

    // Garante que a lista de favoritos do cliente já foi carregada.
    $onInit() {
      this.favoritoService.carregar();
    }

    // Diz se o produto deste coração já está nos favoritos.
    isFavorito() {
      return this.favoritoService.isFavorito(this.idProduto);
    }

    // Favorita ou desfavorita o produto; visitante vai para o login e volta à página.
    alternar(evento) {
      evento.preventDefault();
      evento.stopPropagation();
      if (this.enviando) {
        return;
      }
      this.enviando = true;
      this.favoritoService.carregar()
        .then(() => {
          if (!this.favoritoService.logado) {
            const voltar = this.clienteService.voltarAtual(this.$window.location);
            this.$window.location.href = '/conta/entrar?voltar=' + encodeURIComponent(voltar);
            return null;
          }
          return this.favoritoService.alternar(this.idProduto).then((favorito) => {
            if (favorito) {
              this.onAviso({ texto: 'Adicionado aos favoritos.', tipo: 'sucesso' });
            } else {
              this.onAviso({ texto: 'Removido dos favoritos.', tipo: 'sucesso' });
            }
          });
        })
        .catch((resposta) => {
          const tipo = resposta && resposta.status === 422 ? 'aviso' : 'erro';
          this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: tipo });
        })
        .finally(() => {
          this.enviando = false;
        });
    }

  }

  angular
    .module('luci.favorito')
    .controller('FavoritoController', FavoritoController);
})();
