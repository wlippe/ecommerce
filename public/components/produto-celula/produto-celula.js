// <app-produto-celula nome="" detalhe="" imagem="url">: miniatura (opcional) + nome + código, para células de tabela.
(function () {
  'use strict';

  angular
    .module('luci.produto-celula', ['luci.core'])   // luci.core: diretiva img-fallback
    .component('appProdutoCelula', {
      templateUrl: '/public/components/produto-celula/produto-celula.html',
      bindings: {
        nome: '@',
        detalhe: '@?',   // ex.: CAM-001 · Off-white
        imagem: '@?'     // sem imagem, mostra só o texto
      }
    });
})();
