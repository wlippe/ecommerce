(() => {
  'use strict';

  // <app-filtro-tabela filtro="{termo}" placeholder="..." rotulo-busca="..." atraso="400?" on-change="fn(filtro)">: busca das
  // tabelas do painel, com o campo de busca padrão do site (.campo-busca do base.css). Com atraso (ms, para busca no servidor),
  // só avisa depois desse tempo sem digitar.
  angular
    .module('luci.filtro-tabela', [])
    .component('appFiltroTabela', {
      templateUrl: '/public/components/filtro-tabela/filtro-tabela.html',
      bindings: {
        filtro: '<',
        placeholder: '@',
        rotuloBusca: '@',
        atraso: '@?',
        onChange: '&'
      },
      controller: 'FiltroTabelaController'
    });

  class FiltroTabelaController {

    static get $inject() {
      return ['$timeout'];
    }

    constructor($timeout) {
      this.$timeout = $timeout;
      this.termo = '';
      this.espera = null;
    }

    $onDestroy() {
      this.cancelarEspera();
    }

    cancelarEspera() {
      if (this.espera) {
        this.$timeout.cancel(this.espera);
        this.espera = null;
      }
    }

    $onChanges(mudancas) {
      if (mudancas.filtro && this.filtro) {
        this.termo = this.filtro.termo || '';
      }
    }

    alterou() {
      this.cancelarEspera();
      const atraso = parseInt(this.atraso, 10);
      if (!atraso || atraso < 1) {
        this.onChange({ filtro: { termo: this.termo || '' } });
        return;
      }
      this.espera = this.$timeout(() => {
        this.espera = null;
        this.onChange({ filtro: { termo: this.termo || '' } });
      }, atraso);
    }

  }

  angular
    .module('luci.filtro-tabela')
    .controller('FiltroTabelaController', FiltroTabelaController);
})();
