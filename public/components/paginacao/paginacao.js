(() => {
  'use strict';

  angular
    .module('luci.paginacao', [])
    .component('appPaginacao', {
      templateUrl: '/public/components/paginacao/paginacao.html',
      bindings: {
        pagina: '<',
        total: '<',
        onMudar: '&'
      },
      controller: 'PaginacaoController'
    });

  class PaginacaoController {

    constructor() {
      this.paginas = [];
    }

    $onChanges(mudancas) {
      if (mudancas.total) {
        this.paginas = Array.from({ length: this.total || 0 }, (item, indice) => indice + 1);
      }
    }

    ir(numero) {
      if (numero < 1 || numero > this.total || numero === this.pagina) {
        return;
      }
      this.onMudar({ pagina: numero });
    }

  }

  angular
    .module('luci.paginacao')
    .controller('PaginacaoController', PaginacaoController);
})();
