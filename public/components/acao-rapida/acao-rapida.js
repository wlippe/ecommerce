(function () {
  'use strict';
  angular
    .module('luci.acao-rapida', [])
    .component('appAcaoRapida', {
      templateUrl: '/public/components/acao-rapida/acao-rapida.html',
      bindings: {
        icone: '@',
        tom: '@?',
        titulo: '@',
        descricao: '@',
        onClick: '&'
      }
    });
})();
