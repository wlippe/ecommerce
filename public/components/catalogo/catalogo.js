(() => {
  'use strict';

  angular
    .module('luci.catalogo', ['luci.core'])
    .component('appCatalogo', {
      templateUrl: '/public/components/catalogo/catalogo.html',
      controller: 'CatalogoController'
    });

  class CatalogoController {

    static get $inject() {
      return ['$element', '$q', 'ProdutosService', 'CATALOGO_CONFIG'];
    }

    constructor($element, $q, ProdutosService, config) {
      this.$element = $element;
      this.$q = $q;
      this.produtosService = ProdutosService;
      this.config = config;

      this.tamanhos = [];
      this.carregando = true;
      this.erroCarregar = false;
      this.produtos = [];
      this.coresDisponiveis = [];

      this.filtros = { termo: '', cores: [], tamanho: 'TODOS' };

      this.pagina = 1;
      this.totalPaginas = 1;
      this.filtrados = [];
      this.itensPagina = [];
      this.sugestoes = [];
      this.produtoAtivo = null;
    }

    $onInit() {
      this.$q.all([this.produtosService.listar(), this.produtosService.tamanhos()])
        .then((respostas) => {
          const lista = respostas[0];
          this.tamanhos = respostas[1];
          this.produtos = lista;
          this.coresDisponiveis = this.produtosService.coresDoCatalogo(lista);
          this.atualizar();
        })
        .catch(() => {
          this.erroCarregar = true;
        })
        .finally(() => {
          this.carregando = false;
        });
    }

    definirFiltros(parcial) {
      this.filtros = Object.assign({}, this.filtros, parcial);
      this.pagina = 1;
      this.atualizar();
    }

    buscar(termo) {
      this.definirFiltros({ termo: termo });
    }

    alternarCor(nome) {
      const cores = this.filtros.cores;
      if (cores.indexOf(nome) > -1) {
        this.definirFiltros({ cores: cores.filter((cor) => cor !== nome) });
      } else {
        this.definirFiltros({ cores: [...cores, nome] });
      }
    }

    escolherTamanho(tamanho) {
      this.definirFiltros({ tamanho: tamanho });
    }

    limpar() {
      this.definirFiltros({ termo: '', cores: [], tamanho: 'TODOS' });
    }

    atualizar() {
      const porPagina = this.config.porPagina;
      this.filtrados = this.produtosService.filtrar(this.produtos, this.filtros);
      this.totalPaginas = Math.max(1, Math.ceil(this.filtrados.length / porPagina));
      this.pagina = Math.min(this.pagina, this.totalPaginas);

      const inicio = (this.pagina - 1) * porPagina;
      this.itensPagina = this.filtrados.slice(inicio, inicio + porPagina);
      this.sugestoes = [];
      if (!this.filtrados.length) {
        this.sugestoes = this.produtosService.sugestoes(this.produtos, this.filtrados, 3);
      }
    }

    irParaPagina(numero) {
      this.pagina = numero;
      this.atualizar();

      const vitrine = this.$element[0].querySelector('#vitrine');
      if (vitrine) {
        vitrine.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    }

    textoContagem() {
      if (this.carregando) {
        return 'Carregando…';
      }
      if (this.erroCarregar) {
        return 'Não foi possível carregar os produtos. Recarregue a página.';
      }
      const total = this.filtrados.length;
      return total + (total === 1 ? ' produto encontrado' : ' produtos encontrados');
    }

    abrirProduto(produto) {
      this.produtoAtivo = produto;
    }

    fecharProduto() {
      this.produtoAtivo = null;
    }

  }

  angular
    .module('luci.catalogo')
    .controller('CatalogoController', CatalogoController);
})();
