(() => {
  'use strict';

  class ProdutosService {

    static get $inject() {
      return ['$http'];
    }

    constructor($http) {
      this.$http = $http;
    }

    listar() {
      return this.$http.get('/api/catalogo/produtos').then((resposta) => resposta.data.data || []);
    }

    tamanhos() {
      return this.$http.get('/api/tamanhos')
        .then((resposta) => (resposta.data.data || []).map((tamanho) => tamanho.name));
    }

    normalizar(texto) {
      return String(texto).toLocaleLowerCase('pt-BR');
    }

    ehPromocao(produto) {
      return !!(produto.promoPrice && produto.promoPrice > 0);
    }

    precoEfetivo(produto) {
      if (this.ehPromocao(produto)) {
        return produto.promoPrice;
      }
      return produto.price;
    }

    estoqueCor(cor) {
      return Object.keys(cor.stock).reduce((soma, tamanho) => soma + cor.stock[tamanho], 0);
    }

    estoqueTotal(produto) {
      return produto.colors.reduce((soma, cor) => soma + this.estoqueCor(cor), 0);
    }

    temTamanho(produto, tamanho) {
      return produto.colors.some((cor) => (cor.stock[tamanho] || 0) > 0);
    }

    coresDoCatalogo(lista) {
      const vistas = {};
      const resultado = [];
      lista.forEach((produto) => {
        produto.colors.forEach((cor) => {
          if (this.estoqueCor(cor) > 0 && !vistas[cor.name]) {
            vistas[cor.name] = true;
            resultado.push({ nome: cor.name, hex: cor.hex });
          }
        });
      });
      return resultado;
    }

    coresCorrespondentes(produto, filtros) {
      const cores = (filtros && filtros.cores) || [];
      const tamanho = (filtros && filtros.tamanho) || 'TODOS';
      return produto.colors.filter((cor) => {
        return this.estoqueCor(cor) > 0 &&
          (cores.length === 0 || cores.indexOf(cor.name) > -1) &&
          (tamanho === 'TODOS' || (cor.stock[tamanho] || 0) > 0);
      });
    }

    filtrar(lista, filtros) {
      const termo = this.normalizar((filtros.termo || '').trim());
      return lista.filter((produto) => {
        if (this.estoqueTotal(produto) <= 0) {
          return false;
        }
        const texto = this.normalizar([produto.name, ...produto.colors.map((cor) => cor.name)].join(' '));
        return (!termo || texto.includes(termo)) && this.coresCorrespondentes(produto, filtros).length > 0;
      });
    }

    sugestoes(lista, filtrados, maximo) {
      const ids = filtrados.map((produto) => produto.id);
      return lista
        .filter((produto) => this.estoqueTotal(produto) > 0 && ids.indexOf(produto.id) === -1)
        .slice(0, maximo);
    }

  }

  angular
    .module('luci.core')
    .service('ProdutosService', ProdutosService);
})();
