(() => {
  'use strict';

  // Favoritos e avisos de reposição do cliente (E51; funcionalidade isolada). Serviço próprio, e não o ClienteService, porque guarda
  // estado compartilhado pela tela: a lista de ids favoritos é lida uma vez por tela (carregar) e todos os corações leem dela.
  // Visitante: carregar() responde 401 (sem criar sessão) e logado fica false; o coração leva ao login.
  class FavoritoService {

    // Dependências injetadas pelo AngularJS.
    static get $inject() {
      return ['ApiService'];
    }

    // Guarda o ApiService.
    constructor(ApiService) {
      this.api = ApiService;
      this.logado = false;
      this.carregado = false;
      this.ids = {};
      this.promessa = null;
    }

    // Lê os favoritos uma só vez por tela (as chamadas seguintes reaproveitam a promessa). Nunca falha: erro ou visitante = lista vazia.
    carregar() {
      if (!this.promessa) {
        this.promessa = this.api.get('/api/favoritos')
          .then((lista) => {
            const ids = {};
            (lista || []).forEach((favorito) => {
              ids[favorito.idProduto] = true;
            });
            this.ids = ids;
            this.logado = true;
          })
          .catch(angular.noop)
          .finally(() => {
            this.carregado = true;
          });
      }
      return this.promessa;
    }

    // Diz se o produto está nos favoritos.
    isFavorito(idProduto) {
      return !!this.ids[idProduto];
    }

    // Alterna o favorito (adicionar e remover são idempotentes no servidor); devolve true se ficou favorito. O estado só muda no sucesso.
    alternar(idProduto) {
      if (this.isFavorito(idProduto)) {
        return this.api.post('/api/favoritos/remover', { id_produto: idProduto }).then(() => {
          this.ids = this.semId(idProduto);
          return false;
        });
      }
      return this.api.post('/api/favoritos/adicionar', { id_produto: idProduto }).then(() => {
        this.ids = Object.assign({}, this.ids, { [idProduto]: true });
        return true;
      });
    }

    // Tira o produto do estado local (a tela /conta/favoritos remove pela mesma chamada do coração).
    semId(idProduto) {
      const ids = Object.assign({}, this.ids);
      delete ids[idProduto];
      return ids;
    }

    // Produtos favoritados que continuam publicados, no formato do catálogo (rascunho e arquivado ficam gravados, mas não aparecem).
    produtos() {
      return this.api.get('/api/favoritos/produtos').then((lista) => lista || []);
    }

    // Avisos de reposição pendentes: [{id, idVariacao, idProduto, produto, caminho, cor, tamanho, criadoEm}].
    listarAvisos() {
      return this.api.get('/api/avisos').then((lista) => lista || []);
    }

    // "Avise-me quando chegar" da variação: 201 novo ou 200 o mesmo aviso pendente; 401 visitante, 403 e-mail não confirmado, 422 com disponível.
    criarAviso(idVariacao) {
      return this.api.post('/api/avisos/criar', { id_variacao: idVariacao });
    }

    // Cancela o aviso de volta ao estoque.
    cancelarAviso(id) {
      return this.api.post('/api/avisos/cancelar', { id: id });
    }

  }

  angular
    .module('luci.core')
    .service('FavoritoService', FavoritoService);
})();
