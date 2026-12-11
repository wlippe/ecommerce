(() => {
  'use strict';

  // <app-modal-pergunta aberto pergunta="pergunta ou null (nova)" salvando on-fechar on-salvar="fn(pergunta)">: cadastra ou edita uma pergunta
  // frequente (texto puro: linha em branco separa parágrafos na resposta). Emite a pergunta com o que foi digitado; quem abriu grava e fecha.
  const LIMITE_PERGUNTA = 200;
  const LIMITE_RESPOSTA = 5000;

  angular
    .module('luci.modal-pergunta', ['luci.core', 'luci.modal'])
    .component('appModalPergunta', {
      templateUrl: '/public/components/modal-pergunta/modal-pergunta.html',
      bindings: {
        aberto: '<',
        pergunta: '<',
        salvando: '<',
        onFechar: '&',
        onSalvar: '&'
      },
      controller: 'ModalPerguntaController'
    });

  class ModalPerguntaController {

    // Começa com o formulário em branco e os limites de tamanho.
    constructor() {
      this.limitePergunta = LIMITE_PERGUNTA;
      this.limiteResposta = LIMITE_RESPOSTA;
      this.form = { pergunta: '', resposta: '', ativo: true };
    }

    // Cada abertura recomeça com uma cópia da pergunta (ou em branco, ativa).
    $onChanges(mudancas) {
      if (mudancas.aberto && this.aberto) {
        const p = this.pergunta || {};
        this.form = {
          pergunta: p.pergunta || '',
          resposta: p.resposta || '',
          ativo: this.pergunta ? p.ativo === true : true
        };
      }
    }

    // Pergunta e resposta são obrigatórias.
    isValido() {
      return !!(this.form.pergunta || '').trim() && !!(this.form.resposta || '').trim();
    }

    // Emite a pergunta digitada, com o id do registro aberto na edição.
    salvar() {
      if (this.salvando || !this.isValido()) {
        return;
      }
      this.onSalvar({
        pergunta: {
          id: this.pergunta ? this.pergunta.id : null,
          pergunta: this.form.pergunta.trim(),
          resposta: this.form.resposta.trim(),
          ativo: this.form.ativo === true
        }
      });
    }

  }

  angular
    .module('luci.modal-pergunta')
    .controller('ModalPerguntaController', ModalPerguntaController);
})();
