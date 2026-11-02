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
        cores: '<',
        onFechar: '&',
        onAddTamanho: '&',
        onRemoverTamanho: '&',
        onAddCor: '&',
        onRemoverCor: '&'
      },
      controller: 'ModalAtributosController'
    });

  class ModalAtributosController {

    constructor() {
      this.novoTamanho = '';
      this.novaCor = { nome: '', hex: COR_PADRAO };
    }

    adicionarTamanho() {
      this.onAddTamanho({ nome: this.novoTamanho });
      this.novoTamanho = '';
    }

    adicionarCor() {
      this.onAddCor({ nome: this.novaCor.nome, hex: this.novaCor.hex });
      this.novaCor.nome = '';
    }

  }

  angular
    .module('luci.modal-atributos')
    .controller('ModalAtributosController', ModalAtributosController);
})();
