// <app-modal aberto="bool" on-fechar="fn()" tamanho="lg|xl" rolavel="true" eyebrow="" titulo="" descricao="">
// Moldura de modal Bootstrap controlada por um booleano do pai.
//
//   aberto = true   -> abre o modal
//   aberto = false  -> fecha o modal
//   on-fechar       -> chamado quando o modal TERMINA de fechar (X, ESC, clique fora ou aberto=false),
//                      para o pai atualizar o booleano e limpar o que quiser.
//
// O conteúdo vai no corpo; o que estiver dentro de <modal-rodape> vai no rodapé:
//   <app-modal ...>
//     ...corpo...
//     <modal-rodape><button ...>Cancelar</button></modal-rodape>
//   </app-modal>
(function () {
  'use strict';

  angular
    .module('luci.modal', [])
    .component('appModal', {
      templateUrl: '/public/components/modal/modal.html',
      transclude: { rodape: '?modalRodape' },
      bindings: {
        aberto: '<',
        onFechar: '&',
        tamanho: '@?',     // 'lg' (padrão) ou 'xl'
        rolavel: '@?',     // 'true' deixa a janela rolar inteira
        eyebrow: '@?',
        titulo: '@?',
        descricao: '@?'
      },
      controller: ModalController
    });

  ModalController.$inject = ['$element', '$scope', '$transclude'];
  function ModalController($element, $scope, $transclude) {
    var ctrl = this;
    var elemento = null;
    var modal = null;

    ctrl.idTitulo = 'modal-titulo-' + $scope.$id;
    ctrl.temRodape = $transclude.isSlotFilled('rodape');

    ctrl.$onInit = function () {
      ctrl.classeDialogo = 'modal-' + (ctrl.tamanho || 'lg') + (ctrl.rolavel === 'true' ? ' modal-dialog-scrollable' : '');
    };

    ctrl.$postLink = function () {
      elemento = $element[0].querySelector('.modal');
      modal = bootstrap.Modal.getOrCreateInstance(elemento);
      elemento.addEventListener('hidden.bs.modal', aoFechar);
      if (ctrl.aberto) { modal.show(); }
    };

    ctrl.$onChanges = function (mudancas) {
      if (!mudancas.aberto || !modal) { return; }
      if (ctrl.aberto) { modal.show(); } else { modal.hide(); }
    };

    ctrl.$onDestroy = function () {
      if (elemento) { elemento.removeEventListener('hidden.bs.modal', aoFechar); }
      if (modal) { modal.dispose(); }
    };

    function aoFechar(evento) {
      if (evento.target !== elemento) { return; }
      $scope.$applyAsync(function () { ctrl.onFechar(); });
    }
  }
})();
