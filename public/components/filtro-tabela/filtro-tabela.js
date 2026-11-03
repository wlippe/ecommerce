(() => {
  'use strict';

  // <app-filtro-tabela filtro="{termo}" placeholder="..." rotulo-busca="..." icone="true?" on-change="fn(filtro)">: busca das tabelas do painel.
  angular
    .module('luci.filtro-tabela', [])
    .component('appFiltroTabela', {
      templateUrl: '/public/components/filtro-tabela/filtro-tabela.html',
      bindings: {
        filtro: '<',
        placeholder: '@',
        rotuloBusca: '@',
        icone: '@?',
        onChange: '&'
      },
      controller: 'FiltroTabelaController'
    });

  class FiltroTabelaController {

    constructor() {
      this.termo = '';
      this.comIcone = false;
    }

    $onChanges(mudancas) {
      if (mudancas.filtro && this.filtro) {
        this.termo = this.filtro.termo || '';
      }
      if (mudancas.icone) {
        this.comIcone = this.icone === 'true';
      }
    }

    alterou() {
      this.onChange({ filtro: { termo: this.termo || '' } });
    }

  }

  angular
    .module('luci.filtro-tabela')
    .controller('FiltroTabelaController', FiltroTabelaController);
})();
