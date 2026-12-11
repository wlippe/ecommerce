(() => {
  'use strict';

  // <app-modal-duvida aberto duvida carregando processando on-fechar on-responder="fn(resposta)" on-recusar>: uma dúvida de produto para
  // responder (E58): produto (link "Ver no site" em nova aba), cliente (nome e e-mail, nunca CPF), pergunta e a resposta da loja ("Salvar"
  // publica; editar a resposta de uma publicada vale) e "Recusar" (tira da loja; a confirmação é do container, via on-recusar). Tudo é
  // texto interpolado, nunca HTML. Quem abriu executa e troca a dúvida.
  const LIMITE_RESPOSTA = 1000;

  angular
    .module('luci.modal-duvida', ['luci.core', 'luci.modal', 'luci.status'])
    .component('appModalDuvida', {
      templateUrl: '/public/components/modal-duvida/modal-duvida.html',
      bindings: {
        aberto: '<',
        duvida: '<',
        carregando: '<',
        processando: '<',
        onFechar: '&',
        onResponder: '&',
        onRecusar: '&',
        onAviso: '&'
      },
      controller: 'ModalDuvidaController'
    });

  class ModalDuvidaController {

    // Começa com a resposta vazia e o limite de caracteres.
    constructor() {
      this.limiteResposta = LIMITE_RESPOSTA;
      this.resposta = '';
    }

    // Cada dúvida nova (ou atualizada pelo servidor) recomeça o campo com o que está gravado.
    $onChanges(mudancas) {
      if (mudancas.duvida) {
        this.resposta = (this.duvida && this.duvida.resposta) || '';
      }
    }

    // Exige a resposta preenchida e pede ao container que a publique.
    salvar() {
      if (this.processando) {
        return;
      }
      const resposta = String(this.resposta || '').trim();
      if (!resposta) {
        this.onAviso({ texto: 'Escreva a resposta.', tipo: 'aviso' });
        return;
      }
      this.onResponder({ resposta: resposta });
    }

    // Pede ao container para recusar a dúvida (ele confirma com o administrador).
    recusar() {
      if (!this.processando) {
        this.onRecusar();
      }
    }

  }

  angular
    .module('luci.modal-duvida')
    .controller('ModalDuvidaController', ModalDuvidaController);
})();
