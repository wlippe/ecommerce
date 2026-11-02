// Core: constantes, filtro de moeda e diretiva de imagem de reserva.
(function () {
  'use strict';

  var SEM_IMAGEM = 'data:image/svg+xml;utf8,' + encodeURIComponent(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 460">' +
    '<rect width="400" height="460" fill="#e9e1f8"/>' +
    '<text x="200" y="240" text-anchor="middle" font-family="sans-serif" font-size="22" fill="#7b64b8">Sem imagem</text>' +
    '</svg>'
  );

  angular
    .module('luci.core', [])

    .constant('CATALOGO_CONFIG', {
      tamanhos: ['PP', 'P', 'M', 'G', 'GG'],
      whatsapp: '5547991042195',
      porPagina: 8,
      imagemFallback: SEM_IMAGEM
    })

    // {{ valor | brl }}  ->  R$ 59,90
    .filter('brl', function () {
      return function (valor) {
        return Number(valor || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
      };
    })

    // <img ng-src="..." img-fallback>  ->  troca por "Sem imagem" se a foto falhar
    .directive('imgFallback', ['CATALOGO_CONFIG', function (cfg) {
      return {
        restrict: 'A',
        link: function (scope, elemento) {
          elemento.on('error', function () {
            if (this.src !== cfg.imagemFallback) {
              this.src = cfg.imagemFallback;
            }
          });
        }
      };
    }]);
})();
