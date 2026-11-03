(() => {
  'use strict';

  // <app-modal-produto aberto="..." produto="..." modelos="..." on-fechar on-salvar="fn(produto)" on-aviso="fn(tipo, texto)">:
  // cadastro e edição do produto, com a galeria de imagens (a primeira é a capa).
  angular
    .module('luci.modal-produto', ['luci.modal', 'luci.status', 'luci.galeria-upload'])
    .component('appModalProduto', {
      templateUrl: '/public/components/modal-produto/modal-produto.html',
      bindings: {
        aberto: '<',
        produto: '<',
        modelos: '<',
        onFechar: '&',
        onSalvar: '&',
        onAviso: '&'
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
      this.imagens.filter((imagem) => imagem.file).forEach((imagem) => URL.revokeObjectURL(imagem.url));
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
    }

    // Edição: os dados no mesmo formato do cadastro e as imagens já salvas, identificadas pelo nome do arquivo.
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
      this.imagens = (produto.imagens || []).map((url, indice) => ({
        id: 'salva-' + indice,
        url: url,
        arquivo: url.split('/').pop(),
        nome: 'Imagem ' + (indice + 1)
      }));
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
      const produto = Object.assign({}, this.form, { imagens: this.imagens });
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
