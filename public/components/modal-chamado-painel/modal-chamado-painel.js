(() => {
  'use strict';

  // <app-modal-chamado-painel aberto chamado carregando processando on-fechar on-responder="fn(texto)" on-encerrar on-abrir-pedido="fn(id)"
  // on-aviso="fn(texto, tipo)">: a conversa de um chamado no painel (E58): dados do cliente (nome e e-mail, nunca CPF), o pedido, a
  // situação e o prazo, as mensagens em bolhas (a da loja com o nome do administrador), o campo de resposta e "Encerrar" (a
  // confirmação é de quem abriu). Tudo é texto interpolado, nunca HTML. O campo só limpa se a resposta for gravada.
  const LIMITE_TEXTO = 2000;

  angular
    .module('luci.modal-chamado-painel', ['luci.core', 'luci.modal', 'luci.status'])
    .component('appModalChamadoPainel', {
      templateUrl: '/public/components/modal-chamado-painel/modal-chamado-painel.html',
      bindings: {
        aberto: '<',
        chamado: '<',
        carregando: '<',
        processando: '<',
        onFechar: '&',
        onResponder: '&',
        onEncerrar: '&',
        onAbrirPedido: '&',
        onAviso: '&'
      },
      controller: 'ModalChamadoPainelController'
    });

  class ModalChamadoPainelController {

    // Inicia o campo da resposta.
    constructor() {
      this.limiteTexto = LIMITE_TEXTO;
      this.texto = '';
    }

    // Outro chamado recomeça o campo; o mesmo chamado atualizado (depois de responder) mantém o que foi digitado.
    $onChanges(mudancas) {
      if (mudancas.chamado && (!this.chamado || !mudancas.chamado.previousValue || mudancas.chamado.previousValue.id !== this.chamado.id)) {
        this.texto = '';
      }
    }

    // Envia a resposta ao container e limpa o campo no sucesso.
    enviar() {
      if (this.processando) {
        return;
      }
      const texto = String(this.texto || '').trim();
      if (!texto) {
        this.onAviso({ texto: 'Escreva a resposta.', tipo: 'aviso' });
        return;
      }
      const resultado = this.onResponder({ texto: texto });
      if (resultado && resultado.then) {
        resultado.then(() => {
          this.texto = '';
        }).catch(angular.noop);
      }
    }

  }

  angular
    .module('luci.modal-chamado-painel')
    .controller('ModalChamadoPainelController', ModalChamadoPainelController);
})();
