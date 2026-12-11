(() => {
  'use strict';

  // <app-modal-confirm aberto="..." dados="{titulo, mensagem, detalhe?, botao?, icone?, perigo?, processando?}" on-confirmar="fn()"
  // on-fechar>: pergunta antes de uma ação que não tem volta (excluir, por padrão; perigo: false usa o botão principal, como nas
  // ações do pedido). on-confirmar devolve a promessa da ação; quem abriu fecha o modal no sucesso.
  angular
    .module('luci.modal-confirm', ['luci.modal'])
    .component('appModalConfirm', {
      templateUrl: '/public/components/modal-confirm/modal-confirm.html',
      bindings: {
        aberto: '<',
        dados: '<',
        onConfirmar: '&',
        onFechar: '&'
      },
      controller: 'ModalConfirmController'
    });

  class ModalConfirmController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$q'];
    }

    // Começa sem ação em andamento.
    constructor($q) {
      this.$q = $q;
      this.processando = false;
    }

    // Em caso de erro o modal continua aberto (o container já avisou pelo toast).
    confirmar() {
      if (this.processando) {
        return;
      }
      this.processando = true;
      this.$q.when(this.onConfirmar())
        .catch(angular.noop)
        .finally(() => {
          this.processando = false;
        });
    }

  }

  angular
    .module('luci.modal-confirm')
    .controller('ModalConfirmController', ModalConfirmController);
})();
