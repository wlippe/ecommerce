(() => {
  'use strict';

  // Imagem padrão de produto sem foto (ou com foto quebrada): ícone genérico de imagem em cinza, sem texto nem cor da loja.
  const SEM_IMAGEM = 'data:image/svg+xml;utf8,' + encodeURIComponent(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 460">' +
    '<rect width="400" height="460" fill="#f1f2f4"/>' +
    '<rect x="130" y="170" width="140" height="120" rx="14" fill="none" stroke="#c3c7ce" stroke-width="8"/>' +
    '<circle cx="232" cy="206" r="13" fill="#c3c7ce"/>' +
    '<path d="M138 282l44-50 30 32 18-18 36 36z" fill="#c3c7ce"/>' +
    '</svg>'
  );

  // Nome, sigla, logo, texto do rodapé, filtros visíveis, card do catálogo, WhatsApp, Instagram e dados legais (razão social, CPF ou CNPJ,
  // endereço e contato, já formatados) da loja, escritos pela view (PHP) na meta "loja".
  // O painel atualiza este objeto ao salvar. Sem a meta, vale o padrão: busca e tamanho visíveis.
  const META_LOJA = document.querySelector('meta[name="loja"]');

  // Lê os dados da loja da <meta name="loja"> montada pelo servidor.
  function lerLoja() {
    const dados = (META_LOJA && META_LOJA.dataset) || {};
    let filtros = ['busca', 'tamanho'];
    if (typeof dados.filtros === 'string') {
      filtros = dados.filtros.split(',');
    }
    // Informações ligadas no card do catálogo (LojaService.cardDaPagina converte); sem a meta, as de sempre.
    let card = ['preco', 'desconto', 'selo', 'cores', 'tamanhos'];
    if (typeof dados.card === 'string') {
      card = dados.card.split(',');
    }
    // Páginas institucionais visíveis (slugs); sem a meta, nenhuma (o rodapé não mostra link que daria 404).
    let paginas = [];
    if (typeof dados.paginas === 'string' && dados.paginas !== '') {
      paginas = dados.paginas.split(',');
    }
    // Funcionalidades opcionais efetivas (F03, já com as dependências); sem a meta (null), todas valem.
    let funcionalidades = null;
    if (typeof dados.funcionalidades === 'string') {
      funcionalidades = dados.funcionalidades === '' ? [] : dados.funcionalidades.split(',');
    }
    return {
      nome: dados.nome || 'Incantum',
      sigla: dados.sigla || 'In.',
      logo: dados.logo || null,
      textoRodape: dados.textoRodape || '',
      whatsapp: dados.whatsapp || '',
      instagram: dados.instagram || '',
      razaoSocial: dados.razaoSocial || '',
      documento: dados.documento || '',
      endereco: dados.endereco || '',
      emailContato: dados.emailContato || '',
      telefoneContato: dados.telefoneContato || '',
      paginas: paginas,
      funcionalidades: funcionalidades,
      // Diz se a funcionalidade está ligada (sem lista de funcionalidades, tudo vale).
      temFuncionalidade(chave) {
        return this.funcionalidades === null || this.funcionalidades.indexOf(chave) > -1;
      },
      mensagemFlutuante: dados.mensagemFlutuante || 'Olá! Tenho uma dúvida sobre as camisetas.',
      card: {
        ligados: card,
        textoOferta: dados.cardTextoOferta || 'Oferta',
        posicaoOferta: dados.cardPosicaoOferta || 'superior-esquerdo'
      },
      filtros: {
        busca: filtros.indexOf('busca') > -1,
        tamanho: filtros.indexOf('tamanho') > -1,
        modelagem: filtros.indexOf('modelagem') > -1,
        categoria: filtros.indexOf('categoria') > -1,
        cor: filtros.indexOf('cor') > -1,
        ordem: filtros.indexOf('ordem') > -1,
        preco: filtros.indexOf('preco') > -1
      }
    };
  }

  angular
    .module('luci.core', [])
    .constant('CATALOGO_CONFIG', {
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
    .directive('mascaraTelefone', mascaraTelefone)
    .directive('mascaraCep', mascaraCep)
    .directive('mascaraCpf', mascaraCpf)
    .directive('mascaraDocumento', mascaraDocumento)
    .directive('bannerAjustado', ['$window', bannerAjustado]);

  const ESCALA_MINIMA_BANNER = 0.3;

  // banner-ajustado="estilos" (BannerService.estilos): o banner tem altura fixa; se o texto não couber,
  // reduz todas as letras na mesma proporção (--escala-banner). Refaz ao mudar os estilos, ao digitar
  // e quando a largura muda (tela redimensionada ou banner que estava escondido e aparece).
  function bannerAjustado($window) {
    return {
      restrict: 'A',
      // Liga o ajuste de escala do banner aos eventos de mudança e de redimensionamento.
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
          const campos = banner.querySelectorAll('textarea');
          let escala = 1;
          banner.style.height = 'auto';
          for (let tentativa = 0; tentativa < 6; tentativa++) {
            banner.style.setProperty('--escala-banner', escala);
            // Prévia do painel: os campos (rows="1") crescem com o texto, como os parágrafos do catálogo.
            // Conta em linhas porque o scrollHeight inclui a sobra da fonte em letras grandes.
            campos.forEach((campo) => {
              campo.style.height = 'auto';
              const linha = parseFloat($window.getComputedStyle(campo).lineHeight);
              const extras = Math.round((campo.scrollHeight - campo.clientHeight) / linha);
              campo.style.height = (campo.getBoundingClientRect().height + extras * linha) + 'px';
            });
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
        // No catálogo o texto é corrido: Enter não cria linha nos campos da prévia.
        elemento.on('keydown', (evento) => {
          if (evento.key === 'Enter' && evento.target.tagName === 'TEXTAREA') {
            evento.preventDefault();
          }
        });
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
  const MAXIMO_DIGITOS_TELEFONE = 13;
  const DIGITOS_CEP = 8;
  const DIGITOS_CPF = 11;
  const DIGITOS_CNPJ = 14;

  // Formata um valor em reais (R$ 1.234,56).
  function brl(valor) {
    return Number(valor || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
  }

  // img-fallback: usa a imagem padrão quando o ng-src está vazio (produto sem imagem) ou quando a imagem não carrega.
  function imgFallback(config) {
    return {
      restrict: 'A',
      // Troca a imagem pela padrão quando ela falta ou não carrega.
      link: (scope, elemento, atributos) => {
        const usarPadrao = (src) => {
          if (!src) {
            elemento.attr('src', config.imagemFallback);
          }
        };
        usarPadrao(atributos.ngSrc);
        atributos.$observe('ngSrc', usarPadrao);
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
      // Liga a máscara ao ngModel: formata o que se vê e guarda o valor limpo no model.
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

  // Formata centavos inteiros como 0,00 para o campo de moeda.
  function formatarCentavos(centavos) {
    return (centavos / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  // Mantém só dígitos (sem zeros à esquerda) até o tamanho máximo.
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

  // "5547999999999" vira "+55 (47) 99999-9999"; formata também enquanto digita (fixo com 8 dígitos: 9999-9999).
  function formatarTelefone(numeros) {
    const ddi = numeros.slice(0, 2);
    const ddd = numeros.slice(2, 4);
    const numero = numeros.slice(4);
    let texto = '+' + ddi;
    if (ddd) {
      texto += ' (' + ddd;
    }
    if (numero) {
      const corte = numero.length > 8 ? 5 : 4;
      texto += ') ' + numero.slice(0, corte);
      if (numero.length > corte) {
        texto += '-' + numero.slice(corte);
      }
    }
    return texto;
  }

  // "01001000" vira "01001-000" (também enquanto digita); zeros à esquerda fazem parte do CEP.
  function formatarCep(numeros) {
    if (numeros.length <= 5) {
      return numeros;
    }
    return numeros.slice(0, 5) + '-' + numeros.slice(5);
  }

  // <input mascara-cep ng-model="...">: CEP no formato 00000-000; o model recebe só os dígitos (texto) ou null.
  function mascaraCep() {
    return criarMascara(
      (texto) => formatarCep(texto.replace(/\D/g, '').slice(0, DIGITOS_CEP)),
      (texto) => texto.replace(/\D/g, '') || null,
      (valor) => formatarCep(String(valor).replace(/\D/g, '').slice(0, DIGITOS_CEP))
    );
  }

  // "52998224725" vira "529.982.247-25" (também enquanto digita).
  function formatarCpf(numeros) {
    let texto = numeros.slice(0, 3);
    if (numeros.length > 3) {
      texto += '.' + numeros.slice(3, 6);
    }
    if (numeros.length > 6) {
      texto += '.' + numeros.slice(6, 9);
    }
    if (numeros.length > 9) {
      texto += '-' + numeros.slice(9, 11);
    }
    return texto;
  }

  // "11222333000181" vira "11.222.333/0001-81" (também enquanto digita).
  function formatarCnpj(numeros) {
    let texto = numeros.slice(0, 2);
    if (numeros.length > 2) {
      texto += '.' + numeros.slice(2, 5);
    }
    if (numeros.length > 5) {
      texto += '.' + numeros.slice(5, 8);
    }
    if (numeros.length > 8) {
      texto += '/' + numeros.slice(8, 12);
    }
    if (numeros.length > 12) {
      texto += '-' + numeros.slice(12, 14);
    }
    return texto;
  }

  // Até 11 dígitos é CPF; de 12 a 14, CNPJ.
  function formatarDocumento(numeros) {
    return numeros.length > DIGITOS_CPF ? formatarCnpj(numeros) : formatarCpf(numeros);
  }

  // <input mascara-cpf ng-model="...">: CPF no formato 000.000.000-00; o model recebe só os 11 dígitos (texto, zeros à
  // esquerda mantidos) ou null.
  function mascaraCpf() {
    return criarMascara(
      (texto) => formatarCpf(texto.replace(/\D/g, '').slice(0, DIGITOS_CPF)),
      (texto) => texto.replace(/\D/g, '') || null,
      (valor) => formatarCpf(String(valor).replace(/\D/g, '').slice(0, DIGITOS_CPF))
    );
  }

  // <input mascara-documento ng-model="...">: CPF (000.000.000-00) ou CNPJ (00.000.000/0000-00) pelo número de dígitos;
  // o model recebe só os dígitos (texto) ou null.
  function mascaraDocumento() {
    return criarMascara(
      (texto) => formatarDocumento(texto.replace(/\D/g, '').slice(0, DIGITOS_CNPJ)),
      (texto) => texto.replace(/\D/g, '') || null,
      (valor) => formatarDocumento(String(valor).replace(/\D/g, '').slice(0, DIGITOS_CNPJ))
    );
  }

  // <input mascara-telefone ng-model="...">: celular com DDI e DDD; o model recebe só os dígitos ou null.
  function mascaraTelefone() {
    return criarMascara(
      (texto) => {
        const numeros = texto.replace(/\D/g, '').slice(0, MAXIMO_DIGITOS_TELEFONE);
        return numeros ? formatarTelefone(numeros) : '';
      },
      (texto) => texto.replace(/\D/g, '') || null,
      (valor) => formatarTelefone(String(valor).replace(/\D/g, '').slice(0, MAXIMO_DIGITOS_TELEFONE))
    );
  }
})();
