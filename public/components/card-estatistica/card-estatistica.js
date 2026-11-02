// <app-card-estatistica tom="lilac|mint|peach|rose" icone="bi-box-seam" rotulo="..." valor="n" nota="...">
// Card de número com destaque (ícone opcional).
(function () {
  'use strict';

  angular
    .module('luci.card-estatistica', [])
    .component('appCardEstatistica', {
      templateUrl: '/public/components/card-estatistica/card-estatistica.html',
      bindings: {
        tom: '@',
        icone: '@?',   // classe do Bootstrap Icons, ex.: bi-boxes
        rotulo: '@',
        valor: '<',
        nota: '@'
      }
    });
})();
