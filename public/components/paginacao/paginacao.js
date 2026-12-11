(() => {
  'use strict';

  // <app-paginacao pagina="..." total="..." on-mudar="fn(pagina)" rotulo="?" compacta="true?">: compacta deixa menos espaço acima (tabelas).
  angular
    .module('luci.paginacao', [])
    .component('appPaginacao', {
      templateUrl: '/public/components/paginacao/paginacao.html',
      bindings: {
        pagina: '<',
        total: '<',
        rotulo: '@?',
        compacta: '@?',
        onMudar: '&'
      },
      controller: 'PaginacaoController'
    });

  class PaginacaoController {

    // Começa sem páginas.
    constructor() {
      this.paginas = [];
    }

    // Refaz a lista de números de página quando o total muda.
    $onChanges(mudancas) {
      if (mudancas.total) {
        this.paginas = Array.from({ length: this.total || 0 }, (item, indice) => indice + 1);
      }
    }

    // Vai para a página, ignorando número fora do intervalo ou a página atual.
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
