(() => {
  'use strict';

  angular
    .module('luci.secao-estoque', ['luci.core'])
    .component('appSecaoEstoque', {
      templateUrl: '/public/components/secao-estoque/secao-estoque.html',
      bindings: {
        resumo: '<',
        variacoes: '<',
        onMovimentar: '&'
      },
      controller: 'SecaoEstoqueController'
    });

  class SecaoEstoqueController {

    static get $inject() {
      return ['EstoqueService'];
    }

    constructor(EstoqueService) {
      this.estoqueService = EstoqueService;
      this.filtro = { termo: '', situacao: '' };
      this.opcoes = EstoqueService.opcoesSituacaoEstoque();
      this.linhas = [];
    }

    $onChanges(mudancas) {
      if (mudancas.variacoes) {
        this.aplicar();
      }
    }

    filtrar(filtro) {
      this.filtro = filtro;
      this.aplicar();
    }

    aplicar() {
      this.linhas = this.estoqueService.filtrar(this.variacoes || [], this.filtro, 'nomeProduto');
    }

  }

  angular
    .module('luci.secao-estoque')
    .controller('SecaoEstoqueController', SecaoEstoqueController);
})();
