// <app-modal-produto aberto="bool" tamanhos="[]" cores="[]" on-fechar="fn()" on-salvar="fn(produto)" on-gerenciar="fn()">
// Modal "Cadastrar produto": dados básicos, galeria de imagens e variações (cores x tamanhos com estoque inicial).
// Ao terminar de fechar, o formulário volta ao estado inicial.
// Demonstração: não salva nada; entrega o produto montado em on-salvar para o pai ligar ao backend.
(function () {
  'use strict';

  angular
    .module('luci.modal-produto', ['luci.modal', 'luci.status', 'luci.galeria-upload', 'luci.variacoes-produto'])
    .component('appModalProduto', {
      templateUrl: '/public/components/modal-produto/modal-produto.html',
      bindings: {
        aberto: '<',
        tamanhos: '<',
        cores: '<',
        onFechar: '&',
        onSalvar: '&',      // onSalvar({produto})
        onGerenciar: '&'    // vai para o modal de tamanhos e cores
      },
      controller: ModalProdutoController
    });

  function ModalProdutoController() {
    var ctrl = this;

    ctrl.categorias = ['Básicas', 'Minimalistas', 'Estampadas', 'Casual'];
    reiniciar();

    function reiniciar() {
      (ctrl.imagens || []).forEach(function (imagem) { URL.revokeObjectURL(imagem.url); });
      ctrl.form = { nome: '', sku: '', categoria: ctrl.categorias[0], preco: null, precoPromocional: null, status: 'ativo', descricao: '' };
      ctrl.imagens = [];
      ctrl.variacoes = {};   // objeto novo: <app-variacoes-produto> recomeça com tudo marcado
    }

    ctrl.aoFechar = function () {
      reiniciar();
      ctrl.onFechar();
    };

    ctrl.atualizarImagens = function (imagens) {
      ctrl.imagens = imagens;
    };

    ctrl.enviar = function () {
      ctrl.onSalvar({
        produto: angular.extend({}, ctrl.form, {
          imagens: ctrl.imagens.map(function (imagem) { return imagem.file; }),   // a primeira é a capa
          variacoes: angular.copy(ctrl.variacoes)
        })
      });
    };
  }
})();
