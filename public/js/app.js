// Módulo raiz: apenas junta o core e todos os componentes.
(function () {
  'use strict';

  angular.module('luci', [
    'luci.core',
    'luci.navbar',
    'luci.hero',
    'luci.filtros',
    'luci.produto-card',
    'luci.estado-vazio',
    'luci.paginacao',
    'luci.produto-modal',
    'luci.footer',
    'luci.whatsapp-float',
    'luci.catalogo'
  ]);
})();
