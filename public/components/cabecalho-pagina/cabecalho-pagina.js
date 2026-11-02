(() => {
  'use strict';

  angular
    .module('luci.cabecalho-pagina', [])
    .component('appCabecalhoPagina', {
      templateUrl: '/public/components/cabecalho-pagina/cabecalho-pagina.html',
      transclude: true,
      bindings: {
        eyebrow: '@',
        titulo: '@',
        subtitulo: '@'
      }
    });
})();
