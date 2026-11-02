// Módulo raiz do painel (dashboard.html): junta o core, o footer das outras telas e os componentes do painel.
(function () {
  'use strict';

  angular.module('luci.painel', [
    'luci.core',
    'luci.footer',
    'luci.modal',
    'luci.toast',
    'luci.status',
    'luci.card-estatistica',
    'luci.card-painel',
    'luci.cabecalho-pagina',
    'luci.filtro-tabela',
    'luci.produto-celula',
    'luci.acao-rapida',
    'luci.alerta-estoque',
    'luci.pilula',
    'luci.painel-sidebar',
    'luci.painel-topbar',
    'luci.secao-dashboard',
    'luci.secao-produtos',
    'luci.secao-estoque',
    'luci.secao-atributos',
    'luci.galeria-upload',
    'luci.variacoes-produto',
    'luci.modal-produto',
    'luci.modal-estoque',
    'luci.modal-atributos',
    'luci.painel-view'
  ]);
})();
