// <app-modal-estoque aberto="bool" produtos="[]" tamanhos="[]" cores="[]" on-fechar="fn()" on-registrar="fn(movimentacao)">
// Modal "Registrar movimentação de estoque" (entrada, saída ou ajuste). Demonstração: não altera quantidades.
(function () {
  'use strict';

  angular
    .module('luci.modal-estoque', ['luci.modal'])
    .component('appModalEstoque', {
      templateUrl: '/public/components/modal-estoque/modal-estoque.html',
      bindings: {
        aberto: '<',
        produtos: '<',     // [{name, ...}] para o seletor de produto
        tamanhos: '<',
        cores: '<',        // [{name, hex}]
        onFechar: '&',
        onRegistrar: '&'   // onRegistrar({movimentacao})
      },
      controller: ModalEstoqueController
    });

  function ModalEstoqueController() {
    var ctrl = this;

    ctrl.tipos = ['Entrada', 'Saída', 'Ajuste de inventário'];
    ctrl.form = {};

    ctrl.$onChanges = function (mudancas) {
      // Cor e tamanho precisam sempre existir nas listas atuais
      if (mudancas.cores || mudancas.tamanhos) { ajustarPadroes(); }
    };

    function novoForm() {
      return { produto: null, cor: null, tamanho: null, tipo: ctrl.tipos[0], quantidade: 1, referencia: '', observacoes: '' };
    }

    function ajustarPadroes() {
      var nomes = (ctrl.cores || []).map(function (c) { return c.name; });
      if (nomes.indexOf(ctrl.form.cor) === -1) { ctrl.form.cor = nomes[0] || null; }
      if ((ctrl.tamanhos || []).indexOf(ctrl.form.tamanho) === -1) { ctrl.form.tamanho = (ctrl.tamanhos || [])[0] || null; }
    }

    function reiniciar() {
      ctrl.form = novoForm();
      ajustarPadroes();
    }

    reiniciar();

    ctrl.aoFechar = function () {
      reiniciar();
      ctrl.onFechar();
    };

    ctrl.enviar = function () {
      ctrl.onRegistrar({ movimentacao: angular.copy(ctrl.form) });
    };
  }
})();
