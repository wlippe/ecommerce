(() => {
  'use strict';

  // <app-filtro-tabela filtro="{termo}" placeholder="..." rotulo-busca="..." on-change="fn(filtro)">: busca das tabelas do painel,
  // com o campo de busca padrão do site (.campo-busca do base.css, o mesmo do catálogo).
  angular
    .module('luci.filtro-tabela', [])
    .component('appFiltroTabela', {
      templateUrl: '/public/components/filtro-tabela/filtro-tabela.html',
      bindings: {
        filtro: '<',
        placeholder: '@',
        rotuloBusca: '@',
        onChange: '&'
      },
      controller: 'FiltroTabelaController'
    });

  class FiltroTabelaController {

    constructor() {
      this.termo = '';
    }

    $onChanges(mudancas) {
      if (mudancas.filtro && this.filtro) {
        this.termo = this.filtro.termo || '';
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
