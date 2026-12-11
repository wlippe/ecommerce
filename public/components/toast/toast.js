(() => {
  'use strict';

  // <app-toast notificacao="{tipo, texto}">: mostra a notificação com a cor do tipo ('sucesso' verde, 'aviso' laranja
  // para orientação ao usuário ou 'erro' vermelho; tipo desconhecido vira erro). Uma notificação nova (objeto novo) reabre o toast, que some sozinho após 8 segundos.
  // Aparece sempre no canto superior direito.
  angular
    .module('luci.toast', [])
    .component('appToast', {
      templateUrl: '/public/components/toast/toast.html',
      bindings: {
        notificacao: '<'
      },
      controller: 'ToastController'
    });

  const DURACAO = 8000;

  const TIPOS = {
    sucesso: { classe: 'text-bg-success', icone: 'bi-check-circle' },
    aviso: { classe: 'toast-aviso', icone: 'bi-info-circle' },
    erro: { classe: 'text-bg-danger', icone: 'bi-x-circle' }
  };

  class ToastController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$element', '$timeout'];
    }

    // Guarda o $timeout e inicia o estado do aviso.
    constructor($element, $timeout) {
      this.$element = $element;
      this.$timeout = $timeout;
      this.texto = '';
      this.tipo = TIPOS.sucesso;
      this.urgente = false;
    }

    // Mostra o aviso novo e o esconde depois do tempo de exibição.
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
