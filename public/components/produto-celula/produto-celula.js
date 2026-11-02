(() => {
  'use strict';

  angular
    .module('luci.produto-celula', ['luci.core'])
    .component('appProdutoCelula', {
      templateUrl: '/public/components/produto-celula/produto-celula.html',
      bindings: {
        nome: '@',
        detalhe: '@?',
        imagem: '@?'
      }
    });
})();
