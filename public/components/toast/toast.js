(() => {
  'use strict';

  // <app-toast notificacao="{tipo, texto}">: mostra a notificação com a cor do tipo ('sucesso' verde ou 'erro' vermelho;
  // tipo desconhecido vira erro). Uma notificação nova (objeto novo) reabre o toast, que some sozinho após 8 segundos.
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

  const DURACAO = 8000;

  const TIPOS = {
    sucesso: { classe: 'text-bg-success', icone: 'bi-check-circle' },
    erro: { classe: 'text-bg-danger', icone: 'bi-x-circle' }
  };

  class ToastController {

    static get $inject() {
      return ['$element', '$timeout'];
    }

    constructor($element, $timeout) {
      this.$element = $element;
      this.$timeout = $timeout;
      this.texto = '';
      this.tipo = TIPOS.sucesso;
      this.urgente = false;
    }

    $onChanges(mudancas) {
      if (!mudancas.notificacao || !this.notificacao) {
        return;
      }
      this.texto = this.notificacao.texto;
      this.tipo = TIPOS[this.notificacao.tipo] || TIPOS.erro;
      this.urgente = this.notificacao.tipo === 'erro';
      this.$timeout(() => {
        const elemento = this.$element[0].querySelector('.toast');
        bootstrap.Toast.getOrCreateInstance(elemento, { delay: DURACAO }).show();
      });
    }

  }

  angular
    .module('luci.toast')
    .controller('ToastController', ToastController);
})();
