(() => {
  'use strict';

  angular
    .module('luci.filtros', [])
    .component('appFiltros', {
      templateUrl: '/public/components/filtros/filtros.html',
      bindings: {
        cores: '<',
        tamanhos: '<',
        filtros: '<',
        onCor: '&',
        onTamanho: '&',
        onLimpar: '&'
      },
      controller: 'FiltrosController'
    });

  class FiltrosController {

    constructor() {
      this.opcoesTamanho = ['TODOS'];
    }

    $onChanges(mudancas) {
      if (mudancas.tamanhos) {
        this.opcoesTamanho = ['TODOS', ...(this.tamanhos || [])];
      }
    }

    corAtiva(nome) {
      return !!this.filtros && this.filtros.cores.indexOf(nome) > -1;
    }

    tamanhoAtivo(tamanho) {
      return !!this.filtros && this.filtros.tamanho === tamanho;
    }

  }

  angular
    .module('luci.filtros')
    .controller('FiltrosController', FiltrosController);
})();
