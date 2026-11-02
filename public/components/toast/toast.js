(() => {
  'use strict';

  // <app-toast notificacao="{tipo, texto}">: mostra a notificação com a cor do tipo
  // ('sucesso', 'alerta', 'erro' ou 'info'; padrão 'info'). Uma notificação nova (objeto novo) reabre o toast.
  // elevado="true" sobe o toast para não cobrir botão flutuante no canto (WhatsApp do catálogo).
  angular
    .module('luci.toast', [])
    .component('appToast', {
      templateUrl: '/public/components/toast/toast.html',
      bindings: {
        notificacao: '<',
        elevado: '@?'
      },
      controller: 'ToastController'
    });

  const TIPOS = {
    sucesso: { classe: 'text-bg-success', icone: 'bi-check-circle', fecharClaro: true },
    alerta: { classe: 'text-bg-warning', icone: 'bi-exclamation-triangle', fecharClaro: false },
    erro: { classe: 'text-bg-danger', icone: 'bi-x-circle', fecharClaro: true },
    info: { classe: 'text-bg-primary', icone: 'bi-info-circle', fecharClaro: true }
  };

  class ToastController {

    static get $inject() {
      return ['$element', '$timeout'];
    }

    constructor($element, $timeout) {
      this.$element = $element;
      this.$timeout = $timeout;
      this.texto = '';
      this.tipo = TIPOS.info;
      this.urgente = false;
    }

    $onChanges(mudancas) {
      if (!mudancas.notificacao || !this.notificacao) {
        return;
      }
      this.texto = this.notificacao.texto;
      this.tipo = TIPOS[this.notificacao.tipo] || TIPOS.info;
      this.urgente = this.notificacao.tipo === 'erro';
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
