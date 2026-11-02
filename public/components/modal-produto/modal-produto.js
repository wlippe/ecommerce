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
        categorias: '<',
        modelos: '<',
        onFechar: '&',
        onSalvar: '&',
        onGerenciar: '&'
      },
      controller: 'ModalProdutoController'
    });

  class ModalProdutoController {

    static get $inject() {
      return ['$q'];
    }

    constructor($q) {
      this.$q = $q;
      this.imagens = [];
      this.salvando = false;
      this.reiniciar();
    }

    reiniciar() {
      this.imagens.forEach((imagem) => URL.revokeObjectURL(imagem.url));
      this.form = {
        nome: '',
        sku: '',
        categoria: null,
        modelo: null,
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

    // Em caso de erro o formulário continua preenchido para correção.
    enviar() {
      if (this.salvando) {
        return;
      }
      this.salvando = true;
      const produto = Object.assign({}, this.form, {
        imagens: this.imagens.map((imagem) => imagem.file),
        variacoes: angular.copy(this.variacoes)
      });
      this.$q.when(this.onSalvar({ produto: produto }))
        .catch(angular.noop)
        .finally(() => {
          this.salvando = false;
        });
    }

  }

  angular
    .module('luci.modal-produto')
    .controller('ModalProdutoController', ModalProdutoController);
})();
