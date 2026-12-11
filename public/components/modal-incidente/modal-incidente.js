(() => {
  'use strict';

  // <app-modal-incidente aberto incidente="ModelIncidente ou null (novo)" salvando on-fechar on-salvar="fn(incidente)">: registra ou edita um
  // incidente de segurança (LGPD). Emite o incidente com o que foi digitado (datas como Date); quem abriu grava e fecha.
  const LIMITE_DESCRICAO = 2000;
  const LIMITE_DADOS = 500;
  const LIMITE_MEDIDAS = 2000;

  angular
    .module('luci.modal-incidente', ['luci.core', 'luci.modal'])
    .component('appModalIncidente', {
      templateUrl: '/public/components/modal-incidente/modal-incidente.html',
      bindings: {
        aberto: '<',
        incidente: '<',
        salvando: '<',
        onFechar: '&',
        onSalvar: '&'
      },
      controller: 'ModalIncidenteController'
    });

  class ModalIncidenteController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['IncidenteService'];
    }

    // Guarda o serviço e os limites de tamanho dos campos.
    constructor(IncidenteService) {
      this.incidenteService = IncidenteService;
      this.limiteDescricao = LIMITE_DESCRICAO;
      this.limiteDados = LIMITE_DADOS;
      this.limiteMedidas = LIMITE_MEDIDAS;
      this.form = {};
    }

    // Cada abertura recomeça com uma cópia do incidente (ou em branco).
    $onChanges(mudancas) {
      if (mudancas.aberto && this.aberto) {
        const i = this.incidente || {};
        this.form = {
          ocorridoEm: this.incidenteService.paraData(i.ocorridoEm),
          descricao: i.descricao || '',
          dados: i.dados || '',
          medidas: i.medidas || '',
          anpdEm: this.incidenteService.paraData(i.anpdEm),
          titularesEm: this.incidenteService.paraData(i.titularesEm)
        };
      }
    }

    // Data da ocorrência, descrição, dados afetados e medidas são obrigatórios.
    isValido() {
      const f = this.form;
      return !!f.ocorridoEm && !!(f.descricao || '').trim() && !!(f.dados || '').trim() && !!(f.medidas || '').trim();
    }

    // Emite o incidente digitado, com o id do registro aberto na edição.
    salvar() {
      if (this.salvando || !this.isValido()) {
        return;
      }
      const f = this.form;
      this.onSalvar({
        incidente: {
          id: this.incidente ? this.incidente.id : null,
          ocorridoEm: f.ocorridoEm,
          descricao: f.descricao.trim(),
          dados: f.dados.trim(),
          medidas: f.medidas.trim(),
          anpdEm: f.anpdEm,
          titularesEm: f.titularesEm
        }
      });
    }

  }

  angular
    .module('luci.modal-incidente')
    .controller('ModalIncidenteController', ModalIncidenteController);
})();
