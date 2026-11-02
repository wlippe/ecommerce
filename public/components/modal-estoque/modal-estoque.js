(() => {
  'use strict';

  angular
    .module('luci.modal-estoque', ['luci.modal'])
    .component('appModalEstoque', {
      templateUrl: '/public/components/modal-estoque/modal-estoque.html',
      bindings: {
        aberto: '<',
        produtos: '<',
        tamanhos: '<',
        cores: '<',
        onFechar: '&',
        onRegistrar: '&'
      },
      controller: 'ModalEstoqueController'
    });

  class ModalEstoqueController {

    static get $inject() {
      return ['$q'];
    }

    constructor($q) {
      this.$q = $q;
      this.tipos = ['Entrada', 'Saída', 'Ajuste de inventário'];
      this.salvando = false;
      this.form = {};
      this.reiniciar();
    }

    $onChanges(mudancas) {
      if (mudancas.cores || mudancas.tamanhos) {
        this.ajustarPadroes();
      }
    }

    novoForm() {
      return {
        produto: null,
        cor: null,
        tamanho: null,
        tipo: this.tipos[0],
        quantidade: 1,
        referencia: '',
        observacoes: ''
      };
    }

    ajustarPadroes() {
      const cores = (this.cores || []).map((cor) => cor.nome);
      const tamanhos = (this.tamanhos || []).map((tamanho) => tamanho.nome);
      if (cores.indexOf(this.form.cor) === -1) {
        this.form.cor = cores[0] || null;
      }
      if (tamanhos.indexOf(this.form.tamanho) === -1) {
        this.form.tamanho = tamanhos[0] || null;
      }
    }

    reiniciar() {
      this.form = this.novoForm();
      this.ajustarPadroes();
    }

    aoFechar() {
      this.reiniciar();
      this.onFechar();
    }

    enviar() {
      if (this.salvando) {
        return;
      }
      this.salvando = true;
      this.$q.when(this.onRegistrar({ movimentacao: angular.copy(this.form) }))
        .catch(angular.noop)
        .finally(() => {
          this.salvando = false;
        });
    }

  }

  angular
    .module('luci.modal-estoque')
    .controller('ModalEstoqueController', ModalEstoqueController);
})();
