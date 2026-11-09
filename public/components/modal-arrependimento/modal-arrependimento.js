(() => {
  'use strict';

  // <app-modal-arrependimento aberto="..." pedido="ModelPedido" on-fechar on-confirmar="fn(motivo)">: direito de arrependimento
  // (CDC art. 49) do cliente. Mostra o texto do direito, o motivo opcional (até 500) e a confirmação; on-confirmar devolve a
  // promessa do envio, e quem abriu fecha o modal no sucesso (no erro ele continua aberto e o container avisa pelo toast).
  const TAMANHO_MOTIVO = 500;

  angular
    .module('luci.modal-arrependimento', ['luci.modal'])
    .component('appModalArrependimento', {
      templateUrl: '/public/components/modal-arrependimento/modal-arrependimento.html',
      bindings: {
        aberto: '<',
        pedido: '<',
        onFechar: '&',
        onConfirmar: '&'
      },
      controller: 'ModalArrependimentoController'
    });

  class ModalArrependimentoController {

    static get $inject() {
      return ['$q'];
    }

    constructor($q) {
      this.$q = $q;
      this.tamanhoMotivo = TAMANHO_MOTIVO;
      this.motivo = '';
      this.processando = false;
    }

    // Cada abertura começa com o motivo em branco.
    $onChanges(mudancas) {
      if (mudancas.aberto && this.aberto) {
        this.motivo = '';
      }
    }

    confirmar() {
      if (this.processando) {
        return;
      }
      this.processando = true;
      this.$q.when(this.onConfirmar({ motivo: String(this.motivo || '').trim() }))
        .catch(angular.noop)
        .finally(() => {
          this.processando = false;
        });
    }

  }

  angular
    .module('luci.modal-arrependimento')
    .controller('ModalArrependimentoController', ModalArrependimentoController);
})();
