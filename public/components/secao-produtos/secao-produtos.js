// <app-secao-produtos>: seção "Cadastro de produtos" (tabela com busca e filtro de situação).
(function () {
  'use strict';

  angular
    .module('luci.secao-produtos', ['luci.core'])   // luci.core: AdminService e filtro brl
    .component('appSecaoProdutos', {
      templateUrl: '/public/components/secao-produtos/secao-produtos.html',
      bindings: {
        produtos: '<',
        onNovo: '&'
      },
      controller: SecaoProdutosController
    });

  SecaoProdutosController.$inject = ['AdminService'];
  function SecaoProdutosController(AdminService) {
    var ctrl = this;

    ctrl.filtro = { termo: '', situacao: '' };
    ctrl.opcoes = AdminService.opcoesSituacaoProdutos();
    ctrl.linhas = [];

    ctrl.$onChanges = function (mudancas) {
      if (mudancas.produtos) { aplicar(); }
    };

    ctrl.filtrar = function (filtro) {
      ctrl.filtro = filtro;
      aplicar();
    };

    function aplicar() {
      ctrl.linhas = AdminService.filtrar(ctrl.produtos || [], ctrl.filtro);
    }
  }
})();
