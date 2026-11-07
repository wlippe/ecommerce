(() => {
  'use strict';

  // Vitrine pública: produtos publicados, filtros e estoque por cor e tamanho.
  class CatalogoService {

    static get $inject() {
      return ['ApiService'];
    }

    constructor(ApiService) {
      this.api = ApiService;
    }

    listar() {
      return this.api.get('/api/catalogo/produtos').then((lista) => lista || []);
    }

    tamanhos() {
      return this.api.get('/api/tamanhos').then((lista) => (lista || []).map((tamanho) => tamanho.nome));
    }

    normalizar(texto) {
      return String(texto).toLocaleLowerCase('pt-BR');
    }

    ehPromocao(produto) {
      return !!(produto.precoPromocional && produto.precoPromocional > 0);
    }

    precoEfetivo(produto) {
      if (this.ehPromocao(produto)) {
        return produto.precoPromocional;
      }
      return produto.preco;
    }

    estoqueCor(cor) {
      return Object.keys(cor.estoque).reduce((soma, tamanho) => soma + cor.estoque[tamanho], 0);
    }

    estoqueTotal(produto) {
      return produto.cores.reduce((soma, cor) => soma + this.estoqueCor(cor), 0);
    }

    temTamanho(produto, tamanho) {
      return produto.cores.some((cor) => (cor.estoque[tamanho] || 0) > 0);
    }

    coresDoCatalogo(lista) {
      const vistas = {};
      const resultado = [];
      lista.forEach((produto) => {
        produto.cores.forEach((cor) => {
          if (this.estoqueCor(cor) > 0 && !vistas[cor.nome]) {
            vistas[cor.nome] = true;
            resultado.push({ nome: cor.nome, hex: cor.hex });
          }
        });
      });
      return resultado;
    }

    // Modelagens dos produtos com estoque, em ordem alfabética (produto sem modelagem fica de fora).
    // Tamanhos que o produto tem (grade); sem grade na resposta, todos os cadastrados.
    gradeDoProduto(produto, todos) {
      if (produto && Array.isArray(produto.tamanhos)) {
        return produto.tamanhos;
      }
      return todos || [];
    }

    // Tamanhos do filtro da vitrine: só os que aparecem na grade de algum produto, na ordem dos cadastrados.
    tamanhosDoCatalogo(lista, todos) {
      const vistos = {};
      lista.forEach((produto) => {
        this.gradeDoProduto(produto, todos).forEach((nome) => {
          vistos[nome] = true;
        });
      });
      return (todos || []).filter((nome) => vistos[nome]);
    }

    modelagensDoCatalogo(lista) {
      const vistos = {};
      lista.forEach((produto) => {
        if (produto.modelagem && this.estoqueTotal(produto) > 0) {
          vistos[produto.modelagem] = true;
        }
      });
      return Object.keys(vistos).sort((a, b) => a.localeCompare(b, 'pt-BR'));
    }

    coresCorrespondentes(produto, filtros) {
      const cores = (filtros && filtros.cores) || [];
      const tamanho = (filtros && filtros.tamanho) || '';
      return produto.cores.filter((cor) => {
        return this.estoqueCor(cor) > 0 &&
          (cores.length === 0 || cores.indexOf(cor.nome) > -1) &&
          (!tamanho || (cor.estoque[tamanho] || 0) > 0);
      });
    }

    filtrar(lista, filtros) {
      const termo = this.normalizar((filtros.termo || '').trim());
      const modelagem = filtros.modelagem || '';
      return lista.filter((produto) => {
        if (this.estoqueTotal(produto) <= 0) {
          return false;
        }
        if (modelagem && produto.modelagem !== modelagem) {
          return false;
        }
        const texto = this.normalizar([produto.nome, ...produto.cores.map((cor) => cor.nome)].join(' '));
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
    .service('CatalogoService', CatalogoService);
})();
