(() => {
  'use strict';

  // <app-modal-auditoria aberto registro carregando on-fechar>: um registro da auditoria (ação, autor, data, IP e registro afetado) e,
  // lado a lado, o antes e o depois de cada campo. Só leitura.
  angular
    .module('luci.modal-auditoria', ['luci.core', 'luci.modal'])
    .component('appModalAuditoria', {
      templateUrl: '/public/components/modal-auditoria/modal-auditoria.html',
      bindings: {
        aberto: '<',
        registro: '<',
        carregando: '<',
        onFechar: '&'
      },
      controller: 'ModalAuditoriaController'
    });

  class ModalAuditoriaController {

    // Dependências injetadas pelo Angular.
    static get $inject() {
      return ['AuditoriaService'];
    }

    // Guarda o serviço e inicia os campos vazios.
    constructor(AuditoriaService) {
      this.auditoriaService = AuditoriaService;
      this.campos = [];
      this.data = '';
      this.registroTexto = '';
    }

    // Monta data, rótulo e tabela de campos do registro aberto.
    $onChanges() {
      const registro = this.registro || null;
      this.campos = this.auditoriaService.campos(registro);
      this.data = registro ? this.auditoriaService.formatarData(registro.criadoEm) : '';
      this.registroTexto = registro ? this.auditoriaService.rotuloRegistro(registro) : '';
    }

  }

  angular
    .module('luci.modal-auditoria')
    .controller('ModalAuditoriaController', ModalAuditoriaController);
})();
