(() => {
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
        onSalvar: '&',
        onGerenciar: '&'
      },
      controller: 'ModalProdutoController'
    });

  class ModalProdutoController {

    constructor() {
      this.categorias = ['Básicas', 'Minimalistas', 'Estampadas', 'Casual'];
      this.imagens = [];
      this.reiniciar();
    }

    reiniciar() {
      this.imagens.forEach((imagem) => URL.revokeObjectURL(imagem.url));
      this.form = {
        nome: '',
        sku: '',
        categoria: this.categorias[0],
        preco: null,
        precoPromocional: null,
        status: 'ativo',
        descricao: ''
      };
      this.imagens = [];
      this.variacoes = {};
    }

    aoFechar() {
      this.reiniciar();
      this.onFechar();
    }

    atualizarImagens(imagens) {
      this.imagens = imagens;
    }

    enviar() {
      this.onSalvar({
        produto: Object.assign({}, this.form, {
          imagens: this.imagens.map((imagem) => imagem.file),
          variacoes: angular.copy(this.variacoes)
        })
      });
    }

  }

  angular
    .module('luci.modal-produto')
    .controller('ModalProdutoController', ModalProdutoController);
})();
