// <app-filtros>: chips de cor e tamanho + botão "Limpar".
// Não guarda estado: só mostra o que o pai mandou e avisa o que o usuário clicou.
(function () {
  'use strict';

  angular
    .module('luci.filtros', [])
    .component('appFiltros', {
      templateUrl: '/public/components/filtros/filtros.html',
      bindings: {
        cores: '<',       // [{nome, hex}] cores disponíveis no catálogo
        tamanhos: '<',    // ['PP', 'P', ...]
        filtros: '<',     // {termo, cores: [], tamanho}
        onCor: '&',       // onCor({nome})
        onTamanho: '&',   // onTamanho({tamanho})
        onLimpar: '&'
      },
      controller: FiltrosController
    });

  function FiltrosController() {
    var ctrl = this;
    ctrl.opcoesTamanho = ['TODOS'];

    ctrl.$onChanges = function (mudancas) {
      if (mudancas.tamanhos) {
        ctrl.opcoesTamanho = ['TODOS'].concat(ctrl.tamanhos || []);
      }
    };

    ctrl.corAtiva = function (nome) {
      return !!ctrl.filtros && ctrl.filtros.cores.indexOf(nome) > -1;
    };

    ctrl.tamanhoAtivo = function (tamanho) {
      return !!ctrl.filtros && ctrl.filtros.tamanho === tamanho;
    };
  }
})();
