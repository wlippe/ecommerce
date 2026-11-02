(() => {
  'use strict';

  angular
    .module('luci.modal-produto', ['luci.modal', 'luci.status', 'luci.galeria-upload', 'luci.variacoes-produto'])
    .component('appModalProduto', {
      templateUrl: '/public/components/modal-produto/modal-produto.html',
      bindings: {
        aberto: '<',
        produto: '<',
        tamanhos: '<',
        cores: '<',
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

    $onChanges(mudancas) {
      if (mudancas.produto && this.produto) {
        this.preencher(this.produto);
      }
    }

    reiniciar() {
      this.imagens.forEach((imagem) => URL.revokeObjectURL(imagem.url));
      this.form = {
        id: null,
        nome: '',
        sku: '',
        modelo: null,
        preco: null,
        precoPromocional: null,
        status: 'ativo',
        descricao: ''
      };
      this.imagens = [];
      this.variacoes = {};
    }

    // Edição: só os dados básicos, no mesmo formato do cadastro.
    preencher(produto) {
      this.reiniciar();
      this.form = {
        id: produto.id,
        nome: produto.nome,
        sku: produto.sku || '',
        modelo: produto.modelo,
        preco: produto.preco,
        precoPromocional: produto.precoPromocional,
        status: produto.status,
        descricao: produto.descricao || ''
      };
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
      let produto = Object.assign({}, this.form);
      if (!this.form.id) {
        produto = Object.assign(produto, {
          imagens: this.imagens.map((imagem) => imagem.file),
          variacoes: angular.copy(this.variacoes)
        });
      }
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
