(() => {
  'use strict';

  angular
    .module('luci.toast', [])
    .component('appToast', {
      templateUrl: '/public/components/toast/toast.html',
      bindings: {
        notificacao: '<'
      },
      controller: 'ToastController'
    });

  class ToastController {

    static get $inject() {
      return ['$element', '$timeout'];
    }

    constructor($element, $timeout) {
      this.$element = $element;
      this.$timeout = $timeout;
      this.texto = '';
    }

    $onChanges(mudancas) {
      if (!mudancas.notificacao || !this.notificacao) {
        return;
      }
      this.texto = this.notificacao.texto;
      this.$timeout(() => {
        const elemento = this.$element[0].querySelector('.toast');
        bootstrap.Toast.getOrCreateInstance(elemento).show();
      });
    }

  }

  angular
    .module('luci.toast')
    .controller('ToastController', ToastController);
})();
