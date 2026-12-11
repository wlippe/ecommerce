(() => {
  'use strict';

  // Incidentes de segurança (LGPD) no painel: lista paginada no servidor e cadastro/edição. Não há exclusão.
  class IncidenteService {

    // Dependências injetadas pelo AngularJS.
    static get $inject() {
      return ['ApiService'];
    }

    // Guarda o ApiService.
    constructor(ApiService) {
      this.api = ApiService;
    }

    // params: {pagina, por_pagina, busca, ordem, direcao}; devolve {itens, meta}.
    listarPagina(params) {
      return this.api.getPagina('/api/incidentes', params);
    }

    // Sem id cadastra; com id altera o próprio incidente. ocorridoEm, anpdEm e titularesEm são Date (ou null nos dois últimos).
    salvar(incidente) {
      const dados = {
        ocorrido_em: this.formatarDataHora(incidente.ocorridoEm),
        descricao: incidente.descricao,
        dados: incidente.dados,
        medidas: incidente.medidas,
        anpd_em: this.formatarDia(incidente.anpdEm),
        titulares_em: this.formatarDia(incidente.titularesEm)
      };
      if (incidente.id) {
        dados.id = incidente.id;
      }
      return this.api.post('/api/incidentes/salvar', dados);
    }

    // Date válido vira 'AAAA-MM-DD' (no dia local escolhido); qualquer outra coisa vira null.
    formatarDia(data) {
      if (!(data instanceof Date) || isNaN(data.getTime())) {
        return null;
      }
      const mes = String(data.getMonth() + 1).padStart(2, '0');
      const dia = String(data.getDate()).padStart(2, '0');
      return data.getFullYear() + '-' + mes + '-' + dia;
    }

    // Date válido vira 'AAAA-MM-DD HH:MM'.
    formatarDataHora(data) {
      const dia = this.formatarDia(data);
      if (dia === null) {
        return null;
      }
      return dia + ' ' + String(data.getHours()).padStart(2, '0') + ':' + String(data.getMinutes()).padStart(2, '0');
    }

    // 'AAAA-MM-DD' ou 'AAAA-MM-DD HH:MM:SS' do servidor vira Date local (para os campos de data); vazio ou inválido vira null.
    paraData(texto) {
      const partes = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/.exec(String(texto || ''));
      if (!partes) {
        return null;
      }
      return new Date(+partes[1], +partes[2] - 1, +partes[3], +(partes[4] || 0), +(partes[5] || 0), 0, 0);
    }

    // 'AAAA-MM-DD' vira 'dd/mm/aaaa'; 'AAAA-MM-DD HH:MM:SS' vira 'dd/mm/aaaa HH:MM'; vazio vira '—'.
    formatarData(texto) {
      const partes = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/.exec(String(texto || ''));
      if (!partes) {
        return '—';
      }
      const data = partes[3] + '/' + partes[2] + '/' + partes[1];
      return partes[4] ? data + ' ' + partes[4] + ':' + partes[5] : data;
    }

  }

  angular
    .module('luci.core')
    .service('IncidenteService', IncidenteService);
})();
