(() => {
  'use strict';

  angular
    .module('luci.card-estatistica', [])
    .component('appCardEstatistica', {
      templateUrl: '/public/components/card-estatistica/card-estatistica.html',
      bindings: {
        tom: '@',
        icone: '@?',
        rotulo: '@',
        valor: '<',
        nota: '@'
      }
    });
})();
