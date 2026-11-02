// <app-filtro-tabela filtro="{termo, situacao}" opcoes="[{valor, rotulo}]" placeholder="" rotulo-busca="" icone="true" on-change="fn(filtro)">
// Busca por nome + seleção de situação, acima de uma tabela. Não filtra nada: devolve o filtro novo ao pai.
(function () {
  'use strict';

  angular
    .module('luci.filtro-tabela', [])
    .component('appFiltroTabela', {
      templateUrl: '/public/components/filtro-tabela/filtro-tabela.html',
      bindings: {
        filtro: '<',          // { termo, situacao } atual
        opcoes: '<',          // opções do seletor; a primeira (valor '') significa "todas"
        placeholder: '@',
        rotuloBusca: '@',     // aria-label do campo de busca
        icone: '@?',          // 'true' mostra a lupa dentro do campo
        onChange: '&'         // onChange({filtro})
      },
      controller: FiltroTabelaController
    });

  function FiltroTabelaController() {
    var ctrl = this;
    ctrl.termo = '';
    ctrl.situacao = '';
    ctrl.comIcone = false;

    ctrl.$onChanges = function (mudancas) {
      if (mudancas.filtro && ctrl.filtro) {
        ctrl.termo = ctrl.filtro.termo || '';
        ctrl.situacao = ctrl.filtro.situacao || '';
      }
      if (mudancas.icone) {
        ctrl.comIcone = ctrl.icone === 'true';
      }
    };

    ctrl.alterou = function () {
      ctrl.onChange({ filtro: { termo: ctrl.termo || '', situacao: ctrl.situacao || '' } });
    };
  }
})();
