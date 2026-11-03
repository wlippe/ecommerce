(() => {
  'use strict';

  // <app-produto-celula nome detalhe? imagem?>: nome e detalhe do produto na tabela. Com o atributo imagem, mostra a
  // miniatura (vazia vira a imagem padrão); sem o atributo (tabela de estoque), fica só o texto.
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
