(() => {
  'use strict';

  // <app-favoritos on-aviso="fn(texto, tipo)">: tela /conta/favoritos (E51): os produtos favoritados que continuam publicados (link para
  // a página do produto e o coração para remover) e os avisos de reposição pendentes ("Cancelar"). Carrega a própria lista e avisa
  // pelo toast do container. Produto esgotado continua na lista com a etiqueta "Esgotado"; rascunho e arquivado somem.
  angular
    .module('luci.favoritos', ['luci.core', 'luci.favorito'])
    .component('appFavoritos', {
      templateUrl: '/public/components/favoritos/favoritos.html',
      bindings: {
        onAviso: '&'
      },
      controller: 'FavoritosController'
    });

  class FavoritosController {

    // Dependências injetadas pelo Angular.
    static get $inject() {
      return ['$q', 'ApiService', 'CatalogoService', 'FavoritoService', 'PedidoService', 'LOJA'];
    }

    // Guarda os serviços e o estado inicial da tela (carregando, listas e trava de ação).
    constructor($q, ApiService, CatalogoService, FavoritoService, PedidoService, LOJA) {
      this.loja = LOJA;
      this.$q = $q;
      this.api = ApiService;
      this.catalogoService = CatalogoService;
      this.favoritoService = FavoritoService;
      this.pedidoService = PedidoService;
      this.carregando = true;
      this.produtos = [];
      this.avisos = [];
      this.removendo = null;
      this.cancelando = null;
    }

    // Carrega favoritos, produtos e (se a loja usa) os avisos de reposição de uma vez.
    $onInit() {
      this.$q.all([this.favoritoService.carregar(), this.favoritoService.produtos(), this.loja.temFuncionalidade('reposicao') ? this.favoritoService.listarAvisos() : this.$q.resolve([])])
        .then((respostas) => {
          this.produtos = respostas[1].map((produto) => this.montar(produto));
          this.avisos = respostas[2].map((aviso) => this.montarAviso(aviso));
        })
        .catch((resposta) => this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' }))
        .finally(() => {
          this.carregando = false;
        });
    }

    // Transforma o produto da API na linha exibida, com o preço atual e se está esgotado.
    montar(produto) {
      const promo = this.catalogoService.ehPromocao(produto);
      return {
        id: produto.id,
        nome: produto.nome,
        caminho: produto.caminho,
        capa: produto.capa,
        promo: promo,
        preco: produto.preco,
        precoAtual: promo ? produto.precoPromocional : produto.preco,
        esgotado: this.catalogoService.estoqueTotal(produto) <= 0
      };
    }

    // Acrescenta ao aviso de reposição a data já formatada.
    montarAviso(aviso) {
      return Object.assign({ data: this.pedidoService.formatarData(aviso.criadoEm, true) }, aviso);
    }

    // Tira o favorito pela mesma chamada do coração; a linha sai da lista no sucesso.
    remover(produto) {
      if (this.removendo) {
        return;
      }
      this.removendo = produto.id;
      this.api.post('/api/favoritos/remover', { id_produto: produto.id })
        .then(() => {
          this.favoritoService.ids = this.favoritoService.semId(produto.id);
          this.produtos = this.produtos.filter((item) => item.id !== produto.id);
          this.onAviso({ texto: 'Removido dos favoritos.', tipo: 'sucesso' });
        })
        .catch((resposta) => this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' }))
        .finally(() => {
          this.removendo = null;
        });
    }

    // Cancela um aviso de reposição pendente e tira a linha da lista.
    cancelar(aviso) {
      if (this.cancelando) {
        return;
      }
      this.cancelando = aviso.id;
      this.favoritoService.cancelarAviso(aviso.id)
        .then(() => {
          this.avisos = this.avisos.filter((item) => item.id !== aviso.id);
          this.onAviso({ texto: 'Aviso cancelado.', tipo: 'sucesso' });
        })
        .catch((resposta) => {
          // 404: o aviso já saiu de pendente (foi enviado ou cancelado em outra aba); a lista some com ele
          if (resposta && resposta.status === 404) {
            this.avisos = this.avisos.filter((item) => item.id !== aviso.id);
          }
          this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
        })
        .finally(() => {
          this.cancelando = null;
        });
    }

  }

  angular
    .module('luci.favoritos')
    .controller('FavoritosController', FavoritosController);
})();
