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
      // '' = todos os tamanhos (um nome vazio nunca colide com um tamanho cadastrado).
      this.opcoesTamanho = [''];
    }

    $onChanges(mudancas) {
      if (mudancas.tamanhos) {
        this.opcoesTamanho = ['', ...(this.tamanhos || [])];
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
