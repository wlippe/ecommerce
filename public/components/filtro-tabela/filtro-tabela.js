(() => {
  'use strict';

  angular
    .module('luci.filtro-tabela', [])
    .component('appFiltroTabela', {
      templateUrl: '/public/components/filtro-tabela/filtro-tabela.html',
      bindings: {
        filtro: '<',
        opcoes: '<',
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
      this.situacao = '';
      this.comIcone = false;
    }

    $onChanges(mudancas) {
      if (mudancas.filtro && this.filtro) {
        this.termo = this.filtro.termo || '';
        this.situacao = this.filtro.situacao || '';
      }
      if (mudancas.icone) {
        this.comIcone = this.icone === 'true';
      }
    }

    alterou() {
      this.onChange({ filtro: { termo: this.termo || '', situacao: this.situacao || '' } });
    }

  }

  angular
    .module('luci.filtro-tabela')
    .controller('FiltroTabelaController', FiltroTabelaController);
})();
