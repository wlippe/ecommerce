// <app-paginacao pagina="n" total="n" on-mudar="fn(pagina)">: botões de página.
(function () {
  'use strict';

  angular
    .module('luci.paginacao', [])
    .component('appPaginacao', {
      templateUrl: '/public/components/paginacao/paginacao.html',
      bindings: {
        pagina: '<',     // página atual (1..total)
        total: '<',      // total de páginas
        onMudar: '&'     // onMudar({pagina})
      },
      controller: PaginacaoController
    });

  function PaginacaoController() {
    var ctrl = this;
    ctrl.paginas = [];

    ctrl.$onChanges = function (mudancas) {
      if (mudancas.total) {
        ctrl.paginas = [];
        for (var i = 1; i <= ctrl.total; i++) { ctrl.paginas.push(i); }
      }
    };

    ctrl.ir = function (numero) {
      if (numero < 1 || numero > ctrl.total || numero === ctrl.pagina) { return; }
      ctrl.onMudar({ pagina: numero });
    };
  }
})();
