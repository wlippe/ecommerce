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

    // Dependências injetadas pelo Angular.
    static get $inject() {
      return ['$timeout'];
    }

    // Inicia o termo de busca e a espera pendente.
    constructor($timeout) {
      this.$timeout = $timeout;
      this.termo = '';
      this.espera = null;
    }

    // Cancela a espera pendente ao sair da tela.
    $onDestroy() {
      this.cancelarEspera();
    }

    // Cancela o atraso agendado da busca, se houver.
    cancelarEspera() {
      if (this.espera) {
        this.$timeout.cancel(this.espera);
        this.espera = null;
      }
    }

    // Copia o termo do filtro recebido para o campo.
    $onChanges(mudancas) {
      if (mudancas.filtro && this.filtro) {
        this.termo = this.filtro.termo || '';
      }
    }

    // Avisa o termo digitado, na hora ou depois do atraso configurado.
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
