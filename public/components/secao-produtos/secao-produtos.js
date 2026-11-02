(() => {
  'use strict';

  angular
    .module('luci.secao-produtos', ['luci.core'])
    .component('appSecaoProdutos', {
      templateUrl: '/public/components/secao-produtos/secao-produtos.html',
      bindings: {
        produtos: '<',
        onNovo: '&',
        onEditar: '&'
      },
      controller: 'SecaoProdutosController'
    });

  class SecaoProdutosController {

    static get $inject() {
      return ['EstoqueService'];
    }

    constructor(EstoqueService) {
      this.estoqueService = EstoqueService;
      this.filtro = { termo: '', situacao: '' };
      this.opcoes = EstoqueService.opcoesSituacaoProdutos();
      this.linhas = [];
    }

    $onChanges(mudancas) {
      if (mudancas.produtos) {
        this.aplicar();
      }
    }

    filtrar(filtro) {
      this.filtro = filtro;
      this.aplicar();
    }

    aplicar() {
      this.linhas = this.estoqueService.filtrar(this.produtos || [], this.filtro);
    }

  }

  angular
    .module('luci.secao-produtos')
    .controller('SecaoProdutosController', SecaoProdutosController);
})();
