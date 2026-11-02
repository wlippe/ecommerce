(function () {
  'use strict';

  angular.module('luci.card-painel', []).component('appCardPainel', {
      templateUrl: '/public/components/card-painel/card-painel.html',
      transclude: { acao: '?cardAcao' },
      bindings: {
        titulo: '@',
        subtitulo: '@?',
        quebrar: '@?',
        corpoClasse: '@?'
      },
      controller: CardPainelController
    });

  //CardPainelController.$inject = ['$transclude'];

  class CardPainelController {

    constructor($transclude) {
      this.temAcao = $transclude.isSlotFilled('acao');
    }

  }

})();
