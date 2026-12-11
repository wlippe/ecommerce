(() => {
  'use strict';

  // Banner da vitrine: leitura no catálogo, edição no painel e os estilos (fundo e letras) usados pelos dois.
  const PADRAO = {
    etiqueta: 'Catálogo',
    titulo: 'Camisetas para todos os dias',
    texto: 'Modelos essenciais, cores suaves e tamanhos para você escolher com calma.',
    exibir: true,
    corInicial: '#ffe4d1',
    corFinal: '#ffdfeb',
    seguirInicial: false,
    percentualInicial: 18,
    seguirFinal: false,
    percentualFinal: 10,
    altura: 200,
    tamanhoEtiqueta: 11,
    tamanhoTitulo: 45,
    tamanhoTexto: 16,
    negritoEtiqueta: true,
    negritoTitulo: true,
    negritoTexto: false,
    italicoEtiqueta: false,
    italicoTitulo: false,
    italicoTexto: false
  };

  // Peso de cada texto quando está em negrito (o mesmo do CSS original do banner).
  const PESOS = { Etiqueta: 700, Titulo: 800, Texto: 700 };

  // Faixas em pixels, as mesmas do ModelBanner.
  const ALTURA = { minimo: 100, maximo: 600 };

  const FONTES = {
    tamanhoEtiqueta: { minimo: 9, maximo: 24 },
    tamanhoTitulo: { minimo: 20, maximo: 72 },
    tamanhoTexto: { minimo: 12, maximo: 32 }
  };

  class BannerService {

    // Dependências injetadas pelo AngularJS.
    static get $inject() {
      return ['ApiService', 'LojaService'];
    }

    // Guarda o ApiService e o LojaService.
    constructor(ApiService, LojaService) {
      this.api = ApiService;
      this.lojaService = LojaService;
      this.padrao = PADRAO;
      this.fontes = FONTES;
      this.altura = ALTURA;
    }

    // Banner atual da loja.
    obter() {
      return this.api.get('/api/banner');
    }

    // Grava o banner (texto, cores, tamanhos e imagem).
    salvar(banner) {
      return this.api.post('/api/banner/salvar', {
        etiqueta: banner.etiqueta,
        titulo: banner.titulo,
        texto: banner.texto,
        exibir: banner.exibir,
        cor_inicial: banner.corInicial,
        cor_final: banner.corFinal,
        seguir_inicial: banner.seguirInicial,
        percentual_inicial: banner.percentualInicial,
        seguir_final: banner.seguirFinal,
        percentual_final: banner.percentualFinal,
        altura: banner.altura,
        tamanho_etiqueta: banner.tamanhoEtiqueta,
        tamanho_titulo: banner.tamanhoTitulo,
        tamanho_texto: banner.tamanhoTexto,
        negrito_etiqueta: banner.negritoEtiqueta,
        negrito_titulo: banner.negritoTitulo,
        negrito_texto: banner.negritoTexto,
        italico_etiqueta: banner.italicoEtiqueta,
        italico_titulo: banner.italicoTitulo,
        italico_texto: banner.italicoTexto
      });
    }

    // A altura é fixa; a diretiva banner-ajustado reduz --escala-banner quando o texto não cabe.
    // O título também encolhe em telas estreitas (9vw). Cor que segue a principal usa a cor em uso na página.
    estilos(banner) {
      const dados = Object.assign({}, PADRAO, banner || {});
      const principal = this.lojaService.corAtual();
      const inicial = this.lojaService.fundo(principal, dados.corInicial, dados.seguirInicial, dados.percentualInicial);
      const final = this.lojaService.fundo(principal, dados.corFinal, dados.seguirFinal, dados.percentualFinal);
      return {
        altura: dados.altura,
        fundo: {
          background: 'linear-gradient(120deg, ' + inicial + ' 0%, ' + final + ' 100%)',
          height: dados.altura + 'px'
        },
        etiqueta: this.estiloTexto(dados, 'Etiqueta', this.rem(dados.tamanhoEtiqueta)),
        titulo: this.estiloTexto(dados, 'Titulo', 'min(' + this.rem(dados.tamanhoTitulo) + ', 9vw)'),
        texto: this.estiloTexto(dados, 'Texto', this.rem(dados.tamanhoTexto))
      };
    }

    // Os tamanhos são gravados em px para o texto base de 16px; em rem acompanham o tamanho da fonte do site.
    rem(px) {
      return (px / 16) + 'rem';
    }

    // Estilo inline de um texto do banner a partir dos dados salvos.
    estiloTexto(dados, campo, tamanho) {
      return {
        'font-size': 'calc(' + tamanho + ' * var(--escala-banner, 1))',
        'font-weight': dados['negrito' + campo] ? PESOS[campo] : 400,
        'font-style': dados['italico' + campo] ? 'italic' : 'normal'
      };
    }

  }

  angular
    .module('luci.core')
    .service('BannerService', BannerService);
})();
