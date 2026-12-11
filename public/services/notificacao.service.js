(() => {
  'use strict';

  // Situações das notificações (as mesmas de ModelNotificacao no servidor) e a cor do <app-status> de cada uma.
  const SITUACOES = {
    0: { tipo: 'low', texto: 'Pendente' },
    1: { tipo: 'ok', texto: 'Enviado' },
    2: { tipo: 'out', texto: 'Falha' }
  };
  const SITUACAO_ENVIADO = 1;

  // E-mails dos pedidos no painel: lista paginada no servidor e reenvio.
  class NotificacaoService {

    // Dependências injetadas pelo AngularJS.
    static get $inject() {
      return ['ApiService'];
    }

    // Guarda o ApiService.
    constructor(ApiService) {
      this.api = ApiService;
    }

    // params: {situacao ('abertas', 'enviadas' ou 'todas'), pagina, por_pagina, busca, ordem, direcao}; devolve {itens, meta}.
    listarPagina(params) {
      return this.api.getPagina('/api/notificacoes', params);
    }

    // Reenvia o e-mail pelo id.
    reenviar(notificacao) {
      return this.api.post('/api/notificacoes/reenviar', { id: notificacao.id });
    }

    // Rótulo e classe da situação do e-mail.
    situacao(notificacao) {
      return SITUACOES[notificacao.situacao] || SITUACOES[0];
    }

    // Só e-mail não enviado pode ser reenviado.
    isReenviavel(notificacao) {
      return notificacao.situacao !== SITUACAO_ENVIADO;
    }

    // "2026-11-08 15:30:00" vira "08/11/2026 15:30"; a data vem no fuso da loja.
    formatarData(texto) {
      const partes = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(String(texto || ''));
      if (!partes) {
        return '';
      }
      return partes[3] + '/' + partes[2] + '/' + partes[1] + ' ' + partes[4] + ':' + partes[5];
    }

  }

  angular
    .module('luci.core')
    .service('NotificacaoService', NotificacaoService);
})();
