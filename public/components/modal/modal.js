(() => {
  'use strict';

  // <app-modal aberto="..." on-fechar tamanho="md|lg|xl" rolavel="true?" eyebrow titulo descricao>: modal Bootstrap do painel.
  // tamanho vira a classe modal-<tamanho>; "md" (sem classe no Bootstrap) fica na largura padrão de 500px.
  angular
    .module('luci.modal', [])
    .component('appModal', {
      templateUrl: '/public/components/modal/modal.html',
      transclude: { rodape: '?modalRodape' },
      bindings: {
        aberto: '<',
        onFechar: '&',
        tamanho: '@?',
        rolavel: '@?',
        eyebrow: '@?',
        titulo: '@?',
        descricao: '@?'
      },
      controller: 'ModalController'
    });

  class ModalController {

    static get $inject() {
      return ['$element', '$scope', '$transclude'];
    }

    constructor($element, $scope, $transclude) {
      this.$element = $element;
      this.$scope = $scope;
      this.elemento = null;
      this.modal = null;
      this.idTitulo = 'modal-titulo-' + $scope.$id;
      this.temRodape = $transclude.isSlotFilled('rodape');
      this.aoFechar = this.aoFechar.bind(this);
    }

    $onInit() {
      const rolavel = this.rolavel === 'true' ? ' modal-dialog-scrollable' : '';
      this.classeDialogo = 'modal-' + (this.tamanho || 'lg') + rolavel;
    }

    $postLink() {
      this.elemento = this.$element[0].querySelector('.modal');
      this.modal = bootstrap.Modal.getOrCreateInstance(this.elemento);
      this.elemento.addEventListener('hidden.bs.modal', this.aoFechar);
      if (this.aberto) {
        this.modal.show();
      }
    }

    $onChanges(mudancas) {
      if (!mudancas.aberto || !this.modal) {
        return;
      }
      if (this.aberto) {
        this.modal.show();
      } else {
        this.modal.hide();
      }
    }

    $onDestroy() {
      if (this.elemento) {
        this.elemento.removeEventListener('hidden.bs.modal', this.aoFechar);
      }
      if (this.modal) {
        this.modal.dispose();
      }
    }

    aoFechar(evento) {
      if (evento.target !== this.elemento) {
        return;
      }
      this.$scope.$applyAsync(() => this.onFechar());
    }

  }

  angular
    .module('luci.modal')
    .controller('ModalController', ModalController);
})();
