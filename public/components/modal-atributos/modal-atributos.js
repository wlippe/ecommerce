(function () {
  'use strict';

  angular.module('luci.modal-atributos', ['luci.modal', 'luci.pilula'])
    .component('appModalAtributos', {
      templateUrl: '/public/components/modal-atributos/modal-atributos.html',
      bindings: {
        aberto: '<',
        tamanhos: '<',
        cores: '<',
        onFechar: '&',
        onAddTamanho: '&',       // onAddTamanho({nome})
        onRemoverTamanho: '&',   // onRemoverTamanho({indice})
        onAddCor: '&',           // onAddCor({nome, hex})
        onRemoverCor: '&'        // onRemoverCor({indice})
      },
      controller: ModalAtributosController
    });

  function ModalAtributosController() {
    var ctrl = this;
    var COR_PADRAO = '#b9a8e8';

    ctrl.novoTamanho = '';
    ctrl.novaCor = { 
      nome: '', 
      hex: COR_PADRAO
    };

    ctrl.adicionarTamanho = function () {
      ctrl.onAddTamanho({ 
        nome: ctrl.novoTamanho 
      });
      ctrl.novoTamanho = '';
    };

    ctrl.adicionarCor = function () {
      ctrl.onAddCor({ 
        nome: ctrl.novaCor.nome, 
        hex: ctrl.novaCor.hex 
      });
      ctrl.novaCor.nome = '';   // a cor escolhida continua, como no original
    };
  }
})();
