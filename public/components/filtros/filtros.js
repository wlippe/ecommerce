(() => {
  'use strict';

  // <app-filtros exibir="{tamanho, modelagem, cor}" tamanhos modelagens cores="[{nome, hex}]" filtros on-tamanho on-modelagem on-cor>:
  // barra de filtros do catálogo, na ordem tamanho, modelagem e cor; "exibir" diz quais aparecem (configurado no painel).
  angular
    .module('luci.filtros', [])
    .component('appFiltros', {
      templateUrl: '/public/components/filtros/filtros.html',
      bindings: {
        exibir: '<',
        cores: '<',
        tamanhos: '<',
        modelagens: '<',
        filtros: '<',
        onCor: '&',
        onTamanho: '&',
        onModelagem: '&',
        onLimpar: '&'
      },
      controller: 'FiltrosController'
    });

  class FiltrosController {

    constructor() {
      // '' = todos (um nome vazio nunca colide com um tamanho ou modelagem cadastrados).
      this.opcoesTamanho = [''];
      this.opcoesModelagem = [''];
    }

    $onChanges(mudancas) {
      if (mudancas.tamanhos) {
        this.opcoesTamanho = ['', ...(this.tamanhos || [])];
      }
      if (mudancas.modelagens) {
        this.opcoesModelagem = ['', ...(this.modelagens || [])];
      }
    }

    corAtiva(nome) {
      return !!this.filtros && (this.filtros.cores || []).indexOf(nome) > -1;
    }

    tamanhoAtivo(tamanho) {
      return !!this.filtros && (this.filtros.tamanho || '') === tamanho;
    }

    modelagemAtiva(modelagem) {
      return !!this.filtros && (this.filtros.modelagem || '') === modelagem;
    }

  }

  angular
    .module('luci.filtros')
    .controller('FiltrosController', FiltrosController);
})();
