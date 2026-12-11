(() => {
  'use strict';

  // <app-modal-campanha aberto campanha="campanha ou null (nova)" salvando on-fechar on-salvar="fn(campanha)" on-aviso="fn(texto, tipo)">:
  // cadastra ou edita o rascunho de uma campanha de e-mail (E56). A cada troca de público pede a prévia de destinatários.
  // Emite os campos digitados (com o id do registro aberto, na edição); quem abriu grava e fecha.
  const SEGMENTOS = [
    { id: 1, rotulo: 'Inscritos na newsletter' },
    { id: 2, rotulo: 'Clientes inativos há 90 dias' },
    { id: 3, rotulo: 'Clientes recorrentes' }
  ];

  angular
    .module('luci.modal-campanha', ['luci.core', 'luci.modal'])
    .component('appModalCampanha', {
      templateUrl: '/public/components/modal-campanha/modal-campanha.html',
      bindings: {
        aberto: '<',
        campanha: '<',
        salvando: '<',
        onFechar: '&',
        onSalvar: '&',
        onAviso: '&'
      },
      controller: 'ModalCampanhaController'
    });

  class ModalCampanhaController {

    // Dependências injetadas pelo Angular.
    static get $inject() {
      return ['ApiService', 'ClienteService'];
    }

    // Guarda os serviços e inicia o formulário da campanha.
    constructor(ApiService, ClienteService) {
      this.api = ApiService;
      this.clienteService = ClienteService;
      this.segmentos = SEGMENTOS;
      this.form = this.formVazio();
      this.previa = null;
      this.requisicao = 0;
    }

    // Formulário em branco, com o primeiro segmento.
    formVazio() {
      return { assunto: '', segmento: 1, mensagem: '' };
    }

    // Cada abertura recomeça com uma cópia da campanha (ou em branco) e pede a prévia do público.
    $onChanges(mudancas) {
      if (mudancas.aberto && this.aberto) {
        this.form = this.formVazio();
        if (this.campanha) {
          this.form = { assunto: this.campanha.assunto, segmento: this.campanha.segmento, mensagem: this.campanha.mensagem };
        }
        this.carregarPrevia();
      }
    }

    // Só a última consulta vale; falha só some a prévia (o servidor confere tudo ao salvar e ao iniciar).
    carregarPrevia() {
      const numero = ++this.requisicao;
      this.previa = null;
      return this.clienteService.previaCampanha(this.form.segmento).then((previa) => {
        if (numero === this.requisicao) {
          this.previa = previa;
        }
      }).catch((resposta) => {
        if (numero === this.requisicao && (!resposta || resposta.status !== 401)) {
          this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
        }
      });
    }

    // Texto com a quantidade de destinatários da prévia.
    textoPrevia() {
      if (!this.previa) {
        return 'Calculando destinatários…';
      }
      return this.previa.quantidade + ' destinatário(s) com consentimento.';
    }

    // Diz se assunto e mensagem foram preenchidos.
    isValido() {
      return !!(this.form.assunto || '').trim() && !!(this.form.mensagem || '').trim();
    }

    // Envia a campanha ao container.
    salvar() {
      if (this.salvando || !this.isValido()) {
        return;
      }
      this.onSalvar({
        campanha: {
          id: this.campanha ? this.campanha.id : null,
          assunto: this.form.assunto,
          segmento: Number(this.form.segmento),
          mensagem: this.form.mensagem
        }
      });
    }

  }

  angular
    .module('luci.modal-campanha')
    .controller('ModalCampanhaController', ModalCampanhaController);
})();
