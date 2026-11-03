(() => {
  'use strict';

  const SEM_IMAGEM = 'data:image/svg+xml;utf8,' + encodeURIComponent(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 460">' +
    '<rect width="400" height="460" fill="#ffe4d1"/>' +
    '<text x="200" y="240" text-anchor="middle" font-family="sans-serif" font-size="22" fill="#e8620f">Sem imagem</text>' +
    '</svg>'
  );

  // O número vem do config.php, escrito pela view na meta "whatsapp".
  const META_WHATSAPP = document.querySelector('meta[name="whatsapp"]');

  // Nome, sigla, logo, localização e filtros visíveis da loja, escritos pela view (PHP) na meta "loja".
  // O painel atualiza este objeto ao salvar. Sem a meta, vale o padrão: busca e tamanho visíveis.
  const META_LOJA = document.querySelector('meta[name="loja"]');

  function lerLoja() {
    const dados = (META_LOJA && META_LOJA.dataset) || {};
    let filtros = ['busca', 'tamanho'];
    if (typeof dados.filtros === 'string') {
      filtros = dados.filtros.split(',');
    }
    return {
      nome: dados.nome || 'Incantum',
      sigla: dados.sigla || 'In.',
      logo: dados.logo || null,
      localizacao: dados.localizacao || '',
      filtros: {
        busca: filtros.indexOf('busca') > -1,
        tamanho: filtros.indexOf('tamanho') > -1,
        modelo: filtros.indexOf('modelo') > -1,
        cor: filtros.indexOf('cor') > -1
      }
    };
  }

  angular
    .module('luci.core', [])
    .constant('CATALOGO_CONFIG', {
      whatsapp: META_WHATSAPP ? META_WHATSAPP.content : '',
      porPagina: 20,
      imagemFallback: SEM_IMAGEM
    })
    .constant('LOJA', lerLoja())
    .constant('PAINEL_CONFIG', {
      porPagina: 10
    })
    .filter('brl', () => brl)
    .directive('imgFallback', ['CATALOGO_CONFIG', imgFallback])
    .directive('mascaraMoeda', mascaraMoeda)
    .directive('mascaraInteiro', mascaraInteiro)
    .directive('mascaraCodigo', mascaraCodigo)
    .directive('bannerAjustado', ['$window', bannerAjustado]);

  const ESCALA_MINIMA_BANNER = 0.3;

  // banner-ajustado="estilos" (BannerService.estilos): o banner tem altura fixa; se o texto não couber,
  // reduz todas as letras na mesma proporção (--escala-banner). Refaz ao mudar os estilos, ao digitar
  // e quando a largura muda (tela redimensionada ou banner que estava escondido e aparece).
  function bannerAjustado($window) {
    return {
      restrict: 'A',
      link: (scope, elemento, atributos) => {
        const banner = elemento[0];
        let quadro = null;
        let largura = 0;

        // Altura natural = espaçamento fixo + conteúdo proporcional à escala; mede e corrige algumas vezes
        // porque as quebras de linha mudam quando a letra diminui.
        const ajustar = () => {
          quadro = null;
          const estilos = scope.$eval(atributos.bannerAjustado);
          if (!estilos || !estilos.altura) {
            return;
          }
          const computado = $window.getComputedStyle(banner);
          const espacamento = parseFloat(computado.paddingTop) + parseFloat(computado.paddingBottom);
          let escala = 1;
          banner.style.height = 'auto';
          for (let tentativa = 0; tentativa < 6; tentativa++) {
            banner.style.setProperty('--escala-banner', escala);
            const conteudo = banner.offsetHeight - espacamento;
            const disponivel = estilos.altura - espacamento;
            if (conteudo <= disponivel || conteudo <= 0) {
              break;
            }
            escala = Math.max(ESCALA_MINIMA_BANNER, escala * (disponivel / conteudo));
          }
          banner.style.height = estilos.altura + 'px';
        };

        const agendar = () => {
          if (quadro === null) {
            quadro = $window.requestAnimationFrame(ajustar);
          }
        };

        // Só a largura interessa: a altura muda pelo próprio ajuste.
        const observador = new $window.ResizeObserver((entradas) => {
          const nova = Math.round(entradas[0].contentRect.width);
          if (nova !== largura) {
            largura = nova;
            agendar();
          }
        });

        scope.$watch(atributos.bannerAjustado, agendar);
        elemento.on('input', agendar);
        observador.observe(banner);
        if ($window.document.fonts) {
          $window.document.fonts.ready.then(agendar);
        }
        scope.$on('$destroy', () => {
          observador.disconnect();
          if (quadro !== null) {
            $window.cancelAnimationFrame(quadro);
          }
        });
      }
    };
  }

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
