(() => {
  'use strict';

  angular
    .module('luci.painel-sidebar', [])
    .component('appPainelSidebar', {
      templateUrl: '/public/components/painel-sidebar/painel-sidebar.html',
      bindings: {
        secao: '<',
        aberto: '<',
        usuario: '<',
        iniciais: '<',
        onIr: '&',
        onSair: '&'
      },
      controller: 'PainelSidebarController'
    });

  class PainelSidebarController {

    constructor() {
      this.itens = [
        { id: 'dashboard', rotulo: 'Visão geral', icone: 'bi-house-door' },
        { id: 'produtos', rotulo: 'Cadastro de produtos', icone: 'bi-box-seam' },
        { id: 'estoque', rotulo: 'Controle de estoque', icone: 'bi-boxes' },
        { id: 'atributos', rotulo: 'Tamanhos e cores', icone: 'bi-palette2' },
        { id: 'conta', rotulo: 'Minha conta', icone: 'bi-person-gear' }
      ];
    }

  }

  angular
    .module('luci.painel-sidebar')
    .controller('PainelSidebarController', PainelSidebarController);
})();
