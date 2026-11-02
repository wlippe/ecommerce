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
    .directive('imgFallback', ['CATALOGO_CONFIG', imgFallback])
    .directive('mascaraMoeda', mascaraMoeda)
    .directive('mascaraInteiro', mascaraInteiro)
    .directive('mascaraCodigo', mascaraCodigo);

  // Até 999.999.999,99: mais dígitos que isso são descartados.
  const MAXIMO_DIGITOS_MOEDA = 11;
  const MAXIMO_DIGITOS_INTEIRO = 6;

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

  // Base das máscaras: limpar(texto) devolve o texto exibido; converter(texto) o valor do model; formatar(valor) o inverso.
  function criarMascara(limpar, converter, formatar) {
    return {
      restrict: 'A',
      require: 'ngModel',
      link: (scope, elemento, atributos, ngModel) => {
        ngModel.$parsers.push((texto) => {
          const limpo = limpar(String(texto || ''));
          if (limpo !== texto) {
            ngModel.$setViewValue(limpo);
            ngModel.$render();
          }
          return converter(limpo);
        });
        ngModel.$formatters.push((valor) => {
          if (valor === null || valor === undefined || valor === '') {
            return '';
          }
          return formatar(valor);
        });
      }
    };
  }

  function formatarCentavos(centavos) {
    return (centavos / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function digitos(texto, maximo) {
    return texto.replace(/\D/g, '').replace(/^0+(?=\d)/, '').slice(0, maximo);
  }

  // <input mascara-moeda ng-model="...">: digitação da direita para a esquerda no formato 0,00 (1, 0, 0 vira 1,00).
  // O model recebe número (1.5) ou null com o campo vazio.
  function mascaraMoeda() {
    return criarMascara(
      (texto) => {
        const numeros = digitos(texto, MAXIMO_DIGITOS_MOEDA);
        return numeros ? formatarCentavos(parseInt(numeros, 10)) : '';
      },
      (texto) => (texto ? parseInt(texto.replace(/\D/g, ''), 10) / 100 : null),
      (valor) => (isNaN(Number(valor)) ? '' : formatarCentavos(Math.round(Number(valor) * 100)))
    );
  }

  // <input mascara-inteiro ng-model="...">: só dígitos (até 6); o model recebe número inteiro ou null.
  function mascaraInteiro() {
    return criarMascara(
      (texto) => digitos(texto, MAXIMO_DIGITOS_INTEIRO),
      (texto) => (texto ? parseInt(texto, 10) : null),
      (valor) => (isNaN(parseInt(valor, 10)) ? '' : String(parseInt(valor, 10)))
    );
  }

  // <input mascara-codigo ng-model="...">: maiúsculas, só letras sem acento, números e hífen (SKU, tamanho).
  function mascaraCodigo() {
    return criarMascara(
      (texto) => texto.toUpperCase().replace(/[^A-Z0-9-]/g, ''),
      (texto) => texto,
      (valor) => String(valor).toUpperCase()
    );
  }
})();
