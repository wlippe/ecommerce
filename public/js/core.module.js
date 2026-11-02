(() => {
  'use strict';

  const SEM_IMAGEM = 'data:image/svg+xml;utf8,' + encodeURIComponent(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 460">' +
    '<rect width="400" height="460" fill="#e9e1f8"/>' +
    '<text x="200" y="240" text-anchor="middle" font-family="sans-serif" font-size="22" fill="#7b64b8">Sem imagem</text>' +
    '</svg>'
  );

  // O número vem do config.php, escrito pela view na meta "whatsapp".
  const META_WHATSAPP = document.querySelector('meta[name="whatsapp"]');

  angular
    .module('luci.core', [])
    .constant('CATALOGO_CONFIG', {
      whatsapp: META_WHATSAPP ? META_WHATSAPP.content : '',
      porPagina: 8,
      imagemFallback: SEM_IMAGEM
    })
    .filter('brl', () => brl)
    .directive('imgFallback', ['CATALOGO_CONFIG', imgFallback]);

  function brl(valor) {
    return Number(valor || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
  }

  function imgFallback(config) {
    return {
      restrict: 'A',
      link: (scope, elemento) => {
        elemento.on('error', (evento) => {
          if (evento.target.src !== config.imagemFallback) {
            evento.target.src = config.imagemFallback;
          }
        });
      }
    };
  }
})();
