// <app-secao-estoque>: seção "Controle de estoque" (números + tabela de estoque por cor e tamanho).
(function () {
  'use strict';

  angular
    .module('luci.secao-estoque', ['luci.core'])   // luci.core: AdminService
    .component('appSecaoEstoque', {
      templateUrl: '/public/components/secao-estoque/secao-estoque.html',
      bindings: {
        resumo: '<',          // { unidades, variacoesBaixas, variacoesSem, limite }
        variacoes: '<',
        onMovimentar: '&'     // abre o modal de movimentação (botão do topo e "Ajustar")
      },
      controller: SecaoEstoqueController
    });

  SecaoEstoqueController.$inject = ['AdminService'];
  function SecaoEstoqueController(AdminService) {
    var ctrl = this;

    ctrl.filtro = { termo: '', situacao: '' };
    ctrl.opcoes = AdminService.opcoesSituacaoEstoque();
    ctrl.linhas = [];

    ctrl.$onChanges = function (mudancas) {
      if (mudancas.variacoes) { aplicar(); }
    };

    ctrl.filtrar = function (filtro) {
      ctrl.filtro = filtro;
      aplicar();
    };

    function aplicar() {
      ctrl.linhas = AdminService.filtrar(ctrl.variacoes || [], ctrl.filtro);
    }
  }
})();
