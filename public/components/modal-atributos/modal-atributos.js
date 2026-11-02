(() => {
  'use strict';

  const COR_PADRAO = '#b9a8e8';

  angular
    .module('luci.modal-atributos', ['luci.modal', 'luci.pilula'])
    .component('appModalAtributos', {
      templateUrl: '/public/components/modal-atributos/modal-atributos.html',
      bindings: {
        aberto: '<',
        tamanhos: '<',
        modelagens: '<',
        cores: '<',
        onFechar: '&',
        onSalvar: '&',
        onRemover: '&'
      },
      controller: 'ModalAtributosController'
    });

  class ModalAtributosController {

    static get $inject() {
      return ['$q'];
    }

    constructor($q) {
      this.$q = $q;
      this.novoTamanho = '';
      this.novaModelagem = '';
      this.novaCor = { nome: '', hex: COR_PADRAO };
      this.cancelarEdicoes();
    }

    cancelarEdicoes() {
      this.cancelarEdicaoTamanho();
      this.cancelarEdicaoModelagem();
      this.cancelarEdicaoCor();
    }

    aoFechar() {
      this.cancelarEdicoes();
      this.onFechar();
    }

    // tipo é o nome da rota ('tamanhos', 'modelos', 'cores'); o painel avisa o erro e a promessa só resolve no sucesso.
    salvar(tipo, item, aoConcluir) {
      this.$q.when(this.onSalvar({ tipo: tipo, item: item })).then(aoConcluir).catch(angular.noop);
    }

    remover(tipo, item) {
      this.$q.when(this.onRemover({ tipo: tipo, item: item })).catch(angular.noop);
    }

    adicionarTamanho() {
      this.salvar('tamanhos', { nome: this.novoTamanho }, () => {
        this.novoTamanho = '';
      });
    }

    iniciarEdicaoTamanho(indice) {
      this.cancelarEdicoes();
      this.tamanhoEmEdicao = indice;
      this.tamanhoEditado = this.tamanhos[indice].name;
    }

    salvarEdicaoTamanho(indice) {
      const tamanho = this.tamanhos[indice];
      this.salvar('tamanhos', { id: tamanho.id, nome: this.tamanhoEditado }, () => this.cancelarEdicaoTamanho());
    }

    cancelarEdicaoTamanho() {
      this.tamanhoEmEdicao = null;
      this.tamanhoEditado = '';
    }

    removerTamanho(indice) {
      this.remover('tamanhos', this.tamanhos[indice]);
    }

    adicionarModelagem() {
      this.salvar('modelos', { nome: this.novaModelagem }, () => {
        this.novaModelagem = '';
      });
    }

    iniciarEdicaoModelagem(indice) {
      this.cancelarEdicoes();
      this.modelagemEmEdicao = indice;
      this.modelagemEditada = this.modelagens[indice].name;
    }

    salvarEdicaoModelagem(indice) {
      const modelagem = this.modelagens[indice];
      this.salvar('modelos', { id: modelagem.id, nome: this.modelagemEditada }, () => this.cancelarEdicaoModelagem());
    }

    cancelarEdicaoModelagem() {
      this.modelagemEmEdicao = null;
      this.modelagemEditada = '';
    }

    removerModelagem(indice) {
      this.remover('modelos', this.modelagens[indice]);
    }

    adicionarCor() {
      this.salvar('cores', { nome: this.novaCor.nome, hex: this.novaCor.hex }, () => {
        this.novaCor = { nome: '', hex: COR_PADRAO };
      });
    }

    iniciarEdicaoCor(indice) {
      this.cancelarEdicoes();
      this.corEmEdicao = indice;
      this.corEditada = { nome: this.cores[indice].name, hex: this.cores[indice].hex };
    }

    salvarEdicaoCor(indice) {
      const cor = this.cores[indice];
      this.salvar('cores', { id: cor.id, nome: this.corEditada.nome, hex: this.corEditada.hex }, () => this.cancelarEdicaoCor());
    }

    cancelarEdicaoCor() {
      this.corEmEdicao = null;
      this.corEditada = { nome: '', hex: COR_PADRAO };
    }

    removerCor(indice) {
      this.remover('cores', this.cores[indice]);
    }

  }

  angular
    .module('luci.modal-atributos')
    .controller('ModalAtributosController', ModalAtributosController);
})();
