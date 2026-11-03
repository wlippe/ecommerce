(() => {
  'use strict';

  angular
    .module('luci.painel-topbar', [])
    .component('appPainelTopbar', {
      templateUrl: '/public/components/painel-topbar/painel-topbar.html',
      bindings: {
        titulo: '<',
        iniciais: '<',
        onMenu: '&',
        onConta: '&'
      },
      controller: 'PainelTopbarController'
    });

  class PainelTopbarController {

    constructor() {
      const formato = new Intl.DateTimeFormat('pt-BR', { day: '2-digit', month: 'short', year: 'numeric' });
      this.data = formato.format(new Date());
    }

  }

  angular
    .module('luci.painel-topbar')
    .controller('PainelTopbarController', PainelTopbarController);
})();
