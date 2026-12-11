(() => {
  'use strict';

  angular
    .module('luci.card-painel', [])
    .component('appCardPainel', {
      templateUrl: '/public/components/card-painel/card-painel.html',
      transclude: { acao: '?cardAcao' },
      bindings: {
        titulo: '@',
        subtitulo: '@?',
        quebrar: '@?',
        corpoClasse: '@?'
      },
      controller: 'CardPainelController'
    });

  class CardPainelController {

    // Serviços injetados no controller.
    static get $inject() {
      return ['$transclude'];
    }

    // Descobre se o card recebeu conteúdo no espaço de ação.
    constructor($transclude) {
      this.temAcao = $transclude.isSlotFilled('acao');
    }

  }

  angular
    .module('luci.card-painel')
    .controller('CardPainelController', CardPainelController);
})();
