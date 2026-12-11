(() => {
  'use strict';

  // <app-painel-topbar titulo iniciais on-menu on-conta>: topo do painel com o botão do menu (celular), o título da seção, a data e o avatar de Minha conta.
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

    // Guarda a data de hoje para exibir no topo.
    constructor() {
      const formato = new Intl.DateTimeFormat('pt-BR', { day: '2-digit', month: 'short', year: 'numeric' });
      this.data = formato.format(new Date());
    }

  }

  angular
    .module('luci.painel-topbar')
    .controller('PainelTopbarController', PainelTopbarController);
})();
