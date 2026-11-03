(() => {
  'use strict';

  // <app-secao-visual banner loja tamanhos modelos cores on-salvar-banner="fn(banner)" on-salvar-loja="fn(dados)"
  // on-salvar-filtros="fn(filtros)" on-aviso="fn(texto, tipo)">: visual do site: identidade da loja (nome, localização,
  // logo, cor), banner da vitrine e filtros exibidos no catálogo.
  // Cada bloco tem o próprio rascunho (que já é o preview) e o próprio "Salvar".
  const LIMITES = { etiqueta: 40, titulo: 80, texto: 200, nome: 40, localizacao: 60 };

  // Na ordem em que aparecem no catálogo: busca no topo; depois tamanho, modelagem e cor.
  const OPCOES_FILTRO = [
    { campo: 'busca', rotulo: 'Busca', icone: 'bi-search', ajuda: 'Campo de busca no topo' },
    { campo: 'tamanho', rotulo: 'Tamanho', icone: 'bi-rulers', ajuda: 'Botões de tamanho' },
    { campo: 'modelo', rotulo: 'Modelagem', icone: 'bi-tag', ajuda: 'Botões de modelagem' },
    { campo: 'cor', rotulo: 'Cor', icone: 'bi-palette2', ajuda: 'Botões de cor' }
  ];

  const TIPOS_LOGO = ['image/jpeg', 'image/png', 'image/webp'];
  const TAMANHO_MAXIMO_LOGO = 5 * 1024 * 1024;

  const TEXTOS = [
    { campo: 'Etiqueta', rotulo: 'Etiqueta' },
    { campo: 'Titulo', rotulo: 'Título' },
    { campo: 'Texto', rotulo: 'Texto' }
  ];

  const APARENCIA = ['corInicial', 'corFinal', 'altura', 'tamanhoEtiqueta', 'tamanhoTitulo', 'tamanhoTexto',
    'negritoEtiqueta', 'negritoTitulo', 'negritoTexto', 'italicoEtiqueta', 'italicoTitulo', 'italicoTexto'];

  const CAMPOS = ['etiqueta', 'titulo', 'texto', 'exibir'].concat(APARENCIA);

  angular
    .module('luci.secao-visual', [])
    .component('appSecaoVisual', {
      templateUrl: '/public/components/secao-visual/secao-visual.html',
      bindings: {
        banner: '<',
        loja: '<',
        tamanhos: '<',
        modelos: '<',
        cores: '<',
        onSalvarBanner: '&',
        onSalvarLoja: '&',
        onSalvarFiltros: '&',
        onAviso: '&'
      },
      controller: 'SecaoVisualController'
    });

  class SecaoVisualController {

    static get $inject() {
      return ['$q', '$element', '$scope', '$window', 'BannerService', 'LojaService'];
    }

    constructor($q, $element, $scope, $window, BannerService, LojaService) {
      this.$q = $q;
      this.$element = $element;
      this.$scope = $scope;
      this.url = $window.URL;
      this.bannerService = BannerService;
      this.lojaService = LojaService;
      this.urlPreviewLogo = null;
      this.aoEscolherLogo = this.aoEscolherLogo.bind(this);
      this.limites = LIMITES;
      this.fontes = BannerService.fontes;
      this.alturaBanner = BannerService.altura;
      this.textos = TEXTOS;
      this.salvandoBanner = false;
      this.salvandoLoja = false;
      this.salvandoFiltros = false;
      this.opcoesFiltro = OPCOES_FILTRO;
      this.preview = {};
      this.previewOpcoes = { tamanhos: [], modelos: [], cores: [] };
      this.descartarBanner();
      this.descartarLoja();
      this.descartarFiltros();
    }

    $onChanges(mudancas) {
      if (mudancas.banner) {
        this.descartarBanner();
      }
      if (mudancas.loja) {
        this.descartarLoja();
        this.descartarFiltros();
      }
      if (mudancas.tamanhos || mudancas.modelos || mudancas.cores) {
        this.previewOpcoes = {
          tamanhos: (this.tamanhos || []).map((item) => item.nome),
          modelos: (this.modelos || []).map((item) => item.nome),
          cores: (this.cores || []).map((item) => ({ nome: item.nome, hex: item.hex }))
        };
      }
    }

    // input file não funciona com ng-model: o arquivo escolhido chega pelo evento change.
    $postLink() {
      this.campoLogo = this.$element[0].querySelector('.campo-logo');
      this.campoLogo.addEventListener('change', this.aoEscolherLogo);
    }

    $onDestroy() {
      this.campoLogo.removeEventListener('change', this.aoEscolherLogo);
      this.liberarPreviewLogo();
    }

    // Identidade da loja

    descartarLoja() {
      const loja = this.loja || {};
      this.dadosLoja = {
        nome: loja.nome || '',
        localizacao: loja.localizacao || '',
        corPrincipal: loja.corPrincipal || this.lojaService.corPadrao,
        logo: null,
        removerLogo: false
      };
      this.liberarPreviewLogo();
      this.logoAtual = loja.logo || null;
      if (this.campoLogo) {
        this.campoLogo.value = '';
      }
      this.atualizarCor();
    }

    aoEscolherLogo() {
      const arquivo = this.campoLogo.files[0];
      this.$scope.$applyAsync(() => {
        if (!arquivo) {
          return;
        }
        if (TIPOS_LOGO.indexOf(arquivo.type) === -1) {
          this.onAviso({ tipo: 'erro', texto: 'A logo precisa ser uma imagem JPG, PNG ou WEBP.' });
        } else if (arquivo.size > TAMANHO_MAXIMO_LOGO) {
          this.onAviso({ tipo: 'erro', texto: 'A logo passa do limite de 5 MB.' });
        } else {
          this.liberarPreviewLogo();
          this.urlPreviewLogo = this.url.createObjectURL(arquivo);
          this.dadosLoja = Object.assign({}, this.dadosLoja, { logo: arquivo, removerLogo: false });
        }
        this.campoLogo.value = '';
      });
    }

    escolherLogo() {
      this.campoLogo.click();
    }

    // Tira a logo escolhida agora ou, se não houver, marca a atual para ser apagada ao salvar.
    removerLogo() {
      this.liberarPreviewLogo();
      this.dadosLoja = Object.assign({}, this.dadosLoja, { logo: null, removerLogo: !!this.logoAtual });
    }

    liberarPreviewLogo() {
      if (this.urlPreviewLogo) {
        this.url.revokeObjectURL(this.urlPreviewLogo);
      }
      this.urlPreviewLogo = null;
    }

    // Logo que aparece na prévia: a escolhida agora, a atual (se não foi removida) ou nenhuma (sigla).
    getLogoPreview() {
      if (this.urlPreviewLogo) {
        return this.urlPreviewLogo;
      }
      if (this.dadosLoja.removerLogo) {
        return null;
      }
      return this.logoAtual;
    }

    getSiglaPreview() {
      return this.lojaService.sigla((this.dadosLoja.nome || '').trim());
    }

    restaurarCor() {
      this.dadosLoja = Object.assign({}, this.dadosLoja, { corPrincipal: this.lojaService.corPadrao });
      this.atualizarCor();
    }

    // A prévia usa tons calculados como no base.css (color-mix), sem mudar o resto da página antes de salvar.
    atualizarCor() {
      const cor = this.dadosLoja.corPrincipal;
      this.corClara = this.lojaService.isClara(cor);
      this.preview = {
        botao: { 'background-color': cor, 'border-color': cor },
        link: { color: cor },
        etiqueta: { color: cor },
        selo: {
          'background-color': 'color-mix(in srgb, ' + cor + ' 18%, #fff)',
          color: 'color-mix(in srgb, ' + cor + ' 67%, #000)'
        }
      };
    }

    isLojaAlterada() {
      if (!this.loja) {
        return true;
      }
      return this.dadosLoja.logo !== null
        || this.dadosLoja.removerLogo
        || this.dadosLoja.nome !== (this.loja.nome || '')
        || this.dadosLoja.localizacao !== (this.loja.localizacao || '')
        || this.dadosLoja.corPrincipal !== this.loja.corPrincipal;
    }

    salvarLoja() {
      if (this.salvandoLoja || !this.isLojaAlterada()) {
        return;
      }
      const dados = Object.assign({}, this.dadosLoja, {
        nome: (this.dadosLoja.nome || '').trim(),
        localizacao: (this.dadosLoja.localizacao || '').trim()
      });
      if (!dados.nome) {
        this.onAviso({ tipo: 'erro', texto: 'Informe o nome da loja.' });
        return;
      }
      this.salvandoLoja = true;
      this.$q.when(this.onSalvarLoja({ dados: dados }))
        .catch(angular.noop)
        .finally(() => {
          this.salvandoLoja = false;
        });
    }

    // Filtros do catálogo

    // Sem loja carregada, parte do que a página recebeu do servidor (constante LOJA).
    descartarFiltros() {
      const loja = this.loja;
      if (loja) {
        this.filtros = { busca: loja.filtroBusca, tamanho: loja.filtroTamanho, modelo: loja.filtroModelo, cor: loja.filtroCor };
      } else {
        this.filtros = Object.assign({}, this.lojaService.marca.filtros);
      }
      this.previewSelecao = { tamanho: '', modelo: '', cores: [] };
    }

    // Os toggles trocam o objeto inteiro para o <app-filtros> da prévia receber a mudança ($onChanges).
    alternarFiltro(campo) {
      this.filtros = Object.assign({}, this.filtros, { [campo]: !this.filtros[campo] });
    }

    // A prévia funciona como no catálogo: clicar seleciona, sem filtrar nada.
    previewTamanho(tamanho) {
      this.previewSelecao = Object.assign({}, this.previewSelecao, { tamanho: tamanho });
    }

    previewModelo(modelo) {
      this.previewSelecao = Object.assign({}, this.previewSelecao, { modelo: modelo });
    }

    previewCor(nome) {
      const cores = this.previewSelecao.cores;
      let novas = cores.concat([nome]);
      if (cores.indexOf(nome) > -1) {
        novas = cores.filter((cor) => cor !== nome);
      }
      this.previewSelecao = Object.assign({}, this.previewSelecao, { cores: novas });
    }

    temFiltroVisivel() {
      return this.filtros.tamanho || this.filtros.modelo || this.filtros.cor;
    }

    isFiltrosAlterados() {
      if (!this.loja) {
        return true;
      }
      return this.filtros.busca !== this.loja.filtroBusca
        || this.filtros.tamanho !== this.loja.filtroTamanho
        || this.filtros.modelo !== this.loja.filtroModelo
        || this.filtros.cor !== this.loja.filtroCor;
    }

    salvarFiltros() {
      if (this.salvandoFiltros || !this.isFiltrosAlterados()) {
        return;
      }
      this.salvandoFiltros = true;
      this.$q.when(this.onSalvarFiltros({ filtros: Object.assign({}, this.filtros) }))
        .catch(angular.noop)
        .finally(() => {
          this.salvandoFiltros = false;
        });
    }

    // Banner

    // Sem banner no banco (ou sem algum campo), parte do padrão da vitrine.
    descartarBanner() {
      const origem = Object.assign({}, this.bannerService.padrao, this.banner || {});
      this.rascunho = {};
      CAMPOS.forEach((campo) => {
        this.rascunho[campo] = origem[campo];
      });
      this.rascunho.exibir = origem.exibir === true;
      this.atualizarEstilos();
    }

    // Volta só a aparência (cores, tamanho e estilo das letras) ao padrão; os textos ficam.
    restaurarAparencia() {
      const rascunho = Object.assign({}, this.rascunho);
      APARENCIA.forEach((campo) => {
        rascunho[campo] = this.bannerService.padrao[campo];
      });
      this.rascunho = rascunho;
      this.atualizarEstilos();
    }

    // estilo: 'negrito' ou 'italico'; campo: 'Etiqueta', 'Titulo' ou 'Texto'.
    alternar(estilo, campo) {
      const chave = estilo + campo;
      this.rascunho = Object.assign({}, this.rascunho, { [chave]: !this.rascunho[chave] });
      this.atualizarEstilos();
    }

    atualizarEstilos() {
      this.estilos = this.bannerService.estilos(this.rascunho);
    }

    isBannerAlterado() {
      if (!this.banner) {
        return true;
      }
      return CAMPOS.some((campo) => this.rascunho[campo] !== this.banner[campo]);
    }

    salvarBanner() {
      if (this.salvandoBanner || !this.isBannerAlterado()) {
        return;
      }
      const banner = Object.assign({}, this.rascunho, {
        etiqueta: (this.rascunho.etiqueta || '').trim(),
        titulo: (this.rascunho.titulo || '').trim(),
        texto: (this.rascunho.texto || '').trim()
      });
      if (!banner.etiqueta || !banner.titulo || !banner.texto) {
        this.onAviso({ tipo: 'erro', texto: 'Preencha a etiqueta, o título e o texto do banner.' });
        return;
      }
      this.salvandoBanner = true;
      this.$q.when(this.onSalvarBanner({ banner: banner }))
        .catch(angular.noop)
        .finally(() => {
          this.salvandoBanner = false;
        });
    }

  }

  angular
    .module('luci.secao-visual')
    .controller('SecaoVisualController', SecaoVisualController);
})();
