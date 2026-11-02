// <app-cabecalho-pagina eyebrow="" titulo="" subtitulo="">: título da seção + botões de ação (conteúdo interno).
(function () {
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
