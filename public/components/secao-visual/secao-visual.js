(() => {
  'use strict';

  // <app-secao-visual banner loja tamanhos modelagens categorias cores on-salvar-banner="fn(banner)" on-salvar-loja="fn(dados)"
  // on-salvar-filtros="fn(filtros)" on-salvar-redes="fn(dados)" on-salvar-legais="fn(dados)" on-salvar-card="fn(card)" on-salvar-modal="fn(modal)" on-aviso="fn(texto, tipo)">:
  // personalizar o site: identidade da loja, banner, filtros do catálogo, redes sociais, dados legais e o modal de detalhes do produto.
  // Cada bloco tem o próprio rascunho (que já é o preview) e o próprio "Salvar".
  const LIMITES = { etiqueta: 40, titulo: 80, texto: 200, nome: 40, sigla: 4, textoRodape: 60, mensagem: 200, razaoSocial: 100, emailContato: 150, logradouro: 150, numero: 20, complemento: 100, bairro: 100, cidade: 100 };

  // Mesmos padrões do ModelLoja, usados enquanto a loja não foi carregada.
  const MENSAGEM_FLUTUANTE_PADRAO = 'Olá! Tenho uma dúvida sobre as camisetas.';

  // Na ordem em que aparecem no catálogo: busca no topo; depois tamanho, modelagem, categoria e cor.
  const OPCOES_FILTRO = [
    { campo: 'busca', rotulo: 'Busca', icone: 'bi-search', ajuda: 'Campo de busca no topo' },
    { campo: 'tamanho', rotulo: 'Tamanho', icone: 'bi-rulers', ajuda: 'Botões de tamanho' },
    { campo: 'modelagem', rotulo: 'Modelagem', icone: 'bi-tag', ajuda: 'Botões de modelagem' },
    { campo: 'categoria', rotulo: 'Categoria', icone: 'bi-collection', ajuda: 'Botões de categoria' },
    { campo: 'cor', rotulo: 'Cor', icone: 'bi-palette2', ajuda: 'Botões de cor' },
    { campo: 'ordem', rotulo: 'Ordenar por', icone: 'bi-sort-down', ajuda: 'Lista de ordenação' },
    { campo: 'preco', rotulo: 'Preço', icone: 'bi-cash-coin', ajuda: 'Barra de preço máximo' }
  ];

  // Informações do modal do produto que podem ser ligadas e desligadas (o nome do produto sempre aparece).
  const INFOS_MODAL = [
    { campo: 'imagens', rotulo: 'Imagens', icone: 'bi-images', ajuda: 'Galeria de fotos' },
    { campo: 'preco', rotulo: 'Preço', icone: 'bi-cash-coin', ajuda: 'Valor do produto' },
    { campo: 'sku', rotulo: 'SKU', icone: 'bi-upc', ajuda: 'Código abaixo do nome' },
    { campo: 'modelagem', rotulo: 'Modelagem', icone: 'bi-tag', ajuda: 'Modelagem abaixo do nome' },
    { campo: 'descricao', rotulo: 'Descrição', icone: 'bi-text-paragraph', ajuda: 'Texto do cadastro' },
    { campo: 'cores', rotulo: 'Cores', icone: 'bi-palette2', ajuda: 'Botões de cor' },
    { campo: 'tamanhos', rotulo: 'Tamanhos', icone: 'bi-rulers', ajuda: 'Botões de tamanho' }
  ];

  // Frases fixas do modal: cada uma liga/desliga e tem o texto editável.
  const FRASES_MODAL = [
    { campo: 'etiqueta', texto: 'textoEtiqueta', rotulo: 'Etiqueta do topo', limite: 40 },
    { campo: 'oferta', texto: 'textoOferta', rotulo: 'Selo de oferta (com o preço antigo riscado)', limite: 20 },
    { campo: 'informativo', texto: 'textoInformativo', rotulo: 'Mensagem informativa', limite: 120 },
    { campo: 'botao', texto: 'textoBotao', rotulo: 'Botão do WhatsApp', limite: 40 }
  ];

  // Produto de exemplo da prévia do modal (não existe no banco). Sem imagem, aparece a imagem padrão.
  const PRODUTO_EXEMPLO = {
    id: 0,
    nome: 'Camiseta Exemplo',
    sku: 'CAM-EXEMPLO',
    modelagem: 'T-shirt',
    preco: 89.9,
    precoPromocional: 69.9,
    status: 'ativo',
    descricao: 'Camiseta de algodão com toque macio e caimento confortável. Este é um produto de exemplo, só para a prévia.',
    imagens: []
  };
  const TAMANHOS_EXEMPLO = ['P', 'M', 'G', 'GG'];

  // Informações do card do catálogo que podem ser ligadas e desligadas (o nome e a imagem sempre aparecem).
  const INFOS_CARD = [
    { campo: 'preco', rotulo: 'Preço', icone: 'bi-cash-coin', ajuda: 'Valor do produto' },
    { campo: 'desconto', rotulo: 'Desconto', icone: 'bi-tags', ajuda: 'Selo e preço antigo riscado' },
    { campo: 'cores', rotulo: 'Cores', icone: 'bi-palette2', ajuda: 'Bolinhas das cores' },
    { campo: 'tamanhos', rotulo: 'Tamanhos', icone: 'bi-rulers', ajuda: 'Tamanhos com e sem estoque' },
    { campo: 'modelagem', rotulo: 'Modelagem', icone: 'bi-tag', ajuda: 'Acima do nome' },
    { campo: 'sku', rotulo: 'SKU', icone: 'bi-upc', ajuda: 'Código abaixo do nome' },
    { campo: 'descricao', rotulo: 'Descrição', icone: 'bi-text-paragraph', ajuda: 'Duas linhas do texto do cadastro' },
    { campo: 'oferta', rotulo: 'Oferta', icone: 'bi-percent', ajuda: 'Percentual no selo de oferta' },
    { campo: 'segundaImagem', rotulo: 'Mais imagens', icone: 'bi-images', ajuda: 'Setas para passar as fotos' },
    { campo: 'ultimas', rotulo: 'Últimas unidades', icone: 'bi-hourglass-split', ajuda: 'Aviso com 5 peças ou menos' }
  ];

  // Produtos de exemplo da prévia do card: um em oferta com pouco estoque e um com preço normal.
  const PRODUTOS_CARD_EXEMPLO = [
    { id: -1, nome: 'Camiseta Exemplo', sku: 'CAM-EXEMPLO', modelagem: 'T-shirt', preco: 89.9, precoPromocional: 69.9, estoque: 1,
      descricao: 'Camiseta de algodão com toque macio e caimento confortável para o dia a dia.' },
    { id: -2, nome: 'Camiseta Básica', sku: 'CAM-BASICA', modelagem: 'Oversized', preco: 59.9, precoPromocional: null, estoque: 8,
      descricao: 'Modelagem ampla, gola reforçada e malha que não desbota.' }
  ];
  const CORES_EXEMPLO = [{ nome: 'Preto', hex: '#000000' }, { nome: 'Branco', hex: '#ffffff' }];

  const TIPOS_LOGO = ['image/jpeg', 'image/png', 'image/webp'];
  const TAMANHO_MAXIMO_LOGO = 5 * 1024 * 1024;

  const TEXTOS = [
    { campo: 'Etiqueta', rotulo: 'Etiqueta' },
    { campo: 'Titulo', rotulo: 'Título' },
    { campo: 'Texto', rotulo: 'Texto' }
  ];

  // Fundos do site: cada um tem cor fixa ou segue a cor principal (percentual dela com branco). Padrões = ModelLoja.
  const FUNDOS = [
    { campo: 'Pagina', rotulo: 'Fundo da página', ajuda: 'Atrás do conteúdo e no corpo dos modais.', seguir: true, percentual: 3.5 },
    { campo: 'Cards', rotulo: 'Fundo de cards e menus', ajuda: 'Cards, barra lateral, topo dos modais e campos.', seguir: false, percentual: 3 }
  ];

  // As duas cores do degradê do banner, que também podem seguir a cor principal.
  const CORES_BANNER = [
    { campo: 'Inicial', rotulo: 'Cor inicial' },
    { campo: 'Final', rotulo: 'Cor final' }
  ];

  const APARENCIA = ['corInicial', 'corFinal', 'seguirInicial', 'percentualInicial', 'seguirFinal', 'percentualFinal', 'altura', 'tamanhoEtiqueta', 'tamanhoTitulo', 'tamanhoTexto',
    'negritoEtiqueta', 'negritoTitulo', 'negritoTexto', 'italicoEtiqueta', 'italicoTitulo', 'italicoTexto'];

  // Exibição dos dados legais: o geral e um sim/não por item (o endereço é um item só).
  const ITENS_LEGAIS = [
    { campo: 'legaisRazaoSocial', rotulo: 'Razão social' },
    { campo: 'legaisDocumento', rotulo: 'CPF/CNPJ' },
    { campo: 'legaisEndereco', rotulo: 'Endereço' },
    { campo: 'legaisEmail', rotulo: 'E-mail' },
    { campo: 'legaisTelefone', rotulo: 'Telefone' }
  ];
  const CAMPOS_EXIBICAO = ['legais'].concat(ITENS_LEGAIS.map((item) => item.campo));

  const CAMPOS = ['etiqueta', 'titulo', 'texto', 'exibir'].concat(APARENCIA);

  angular
    .module('luci.secao-visual', [])
    .component('appSecaoVisual', {
      templateUrl: '/public/components/secao-visual/secao-visual.html',
      bindings: {
        banner: '<',
        loja: '<',
        tamanhos: '<',
        modelagens: '<',
        categorias: '<',
        cores: '<',
        onSalvarBanner: '&',
        onSalvarLoja: '&',
        onSalvarFiltros: '&',
        onSalvarRedes: '&',
        onSalvarLegais: '&',
        onSalvarCard: '&',
        onSalvarModal: '&',
        onAviso: '&'
      },
      controller: 'SecaoVisualController'
    });

  class SecaoVisualController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$q', '$element', '$scope', '$window', 'ApiService', 'BannerService', 'FreteService', 'LojaService', 'CatalogoService'];
    }

    // Guarda os serviços e inicia os formulários de personalização do site.
    constructor($q, $element, $scope, $window, ApiService, BannerService, FreteService, LojaService, CatalogoService) {
      this.$q = $q;
      this.$element = $element;
      this.$scope = $scope;
      this.url = $window.URL;
      this.api = ApiService;
      this.bannerService = BannerService;
      this.freteService = FreteService;
      this.lojaService = LojaService;
      this.urlPreviewLogo = null;
      this.aoEscolherLogo = this.aoEscolherLogo.bind(this);
      this.limites = LIMITES;
      this.fontes = BannerService.fontes;
      this.opcoesFonte = LojaService.fontes;
      this.tamanhoFonte = LojaService.tamanhoFonte;
      this.previewFonte = {};
      this.fundos = FUNDOS;
      this.coresBanner = CORES_BANNER;
      this.previewFundos = {};
      this.previewCoresBanner = {};
      this.alturaBanner = BannerService.altura;
      this.textos = TEXTOS;
      // Seções expansíveis: todas começam recolhidas.
      this.secoes = { loja: false, banner: false, filtros: false, redes: false, legais: false, card: false, modal: false };
      this.salvandoBanner = false;
      this.salvandoLoja = false;
      this.salvandoFiltros = false;
      this.salvandoRedes = false;
      this.salvandoLegais = false;
      this.itensLegais = ITENS_LEGAIS;
      this.buscandoCep = false;
      this.ufs = FreteService.ufs;
      this.salvandoModal = false;
      this.salvandoCard = false;
      this.infosCard = INFOS_CARD;
      this.posicoesOferta = LojaService.posicoesOferta;
      this.produtosCardPrevia = [];
      this.infosModal = INFOS_MODAL;
      this.frasesModal = FRASES_MODAL;
      this.produtoPrevia = null;
      this.modalPrevia = null;
      this.filtrosPrevia = { termo: '', cores: [], tamanho: '', modelagem: '', categoria: '' };
      this.opcoesFiltro = OPCOES_FILTRO;
      this.ordensPrevia = CatalogoService.ordens;
      // Faixa só de exemplo: no catálogo ela vem do menor e do maior preço da vitrine.
      this.faixaPrevia = { min: 40, max: 150 };
      this.preview = {};
      this.previewOpcoes = { tamanhos: [], modelagens: [], categorias: [], cores: [] };
      this.descartarBanner();
      this.descartarLoja();
      this.descartarFiltros();
      this.descartarRedes();
      this.descartarLegais();
      this.descartarCard();
      this.descartarModal();
      this.montarPreviaCard();
    }

    // Refaz os formulários com o que veio do servidor quando loja ou banner mudam.
    $onChanges(mudancas) {
      if (mudancas.banner) {
        this.descartarBanner();
      }
      if (mudancas.loja) {
        this.descartarLoja();
        this.descartarFiltros();
        this.descartarRedes();
        this.descartarLegais();
        this.descartarCard();
        this.descartarModal();
      }
      if (mudancas.tamanhos || mudancas.modelagens || mudancas.categorias || mudancas.cores) {
        this.previewOpcoes = {
          tamanhos: (this.tamanhos || []).map((item) => item.nome),
          modelagens: (this.modelagens || []).map((item) => item.nome),
          categorias: (this.categorias || []).filter((item) => item.ativo).map((item) => item.nome),
          cores: (this.cores || []).map((item) => ({ nome: item.nome, hex: item.hex }))
        };
        this.montarPreviaCard();
      }
    }

    // input file não funciona com ng-model: o arquivo escolhido chega pelo evento change.
    $postLink() {
      this.campoLogo = this.$element[0].querySelector('.campo-logo');
      this.campoLogo.addEventListener('change', this.aoEscolherLogo);
    }

    // Abre ou fecha um card recolhível.
    alternarSecao(nome) {
      this.secoes = Object.assign({}, this.secoes, { [nome]: !this.secoes[nome] });
    }

    // Solta o ouvinte do campo da logo e libera a prévia.
    $onDestroy() {
      this.campoLogo.removeEventListener('change', this.aoEscolherLogo);
      this.liberarPreviewLogo();
    }

    // Identidade da loja

    // Volta o formulário da identidade ao que está salvo.
    descartarLoja() {
      const loja = this.loja || {};
      this.dadosLoja = {
        nome: loja.nome || '',
        sigla: loja.siglaPersonalizada || '',
        textoRodape: loja.textoRodape || '',
        corPrincipal: loja.corPrincipal || this.lojaService.corPadrao,
        corPagina: loja.corPagina || '#ffffff',
        seguirPagina: this.valorOuPadrao(loja.seguirPagina, FUNDOS[0].seguir),
        percentualPagina: this.valorOuPadrao(loja.percentualPagina, FUNDOS[0].percentual),
        corCards: loja.corCards || '#ffffff',
        seguirCards: this.valorOuPadrao(loja.seguirCards, FUNDOS[1].seguir),
        percentualCards: this.valorOuPadrao(loja.percentualCards, FUNDOS[1].percentual),
        fonte: loja.fonte || this.lojaService.fontePadrao,
        tamanhoFonte: loja.tamanhoFonte || this.lojaService.tamanhoFonte.padrao,
        logo: null,
        removerLogo: false
      };
      this.liberarPreviewLogo();
      this.logoAtual = loja.logo || null;
      if (this.campoLogo) {
        this.campoLogo.value = '';
      }
      this.atualizarCor();
      this.atualizarFonte();
    }

    // Valida a imagem escolhida (tipo e tamanho) e mostra a prévia.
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

    // Abre o seletor de arquivo da logo.
    escolherLogo() {
      this.campoLogo.click();
    }

    // Tira a logo escolhida agora ou, se não houver, marca a atual para ser apagada ao salvar.
    removerLogo() {
      this.liberarPreviewLogo();
      this.dadosLoja = Object.assign({}, this.dadosLoja, { logo: null, removerLogo: !!this.logoAtual });
    }

    // Libera a URL temporária da prévia da logo.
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

    // Sigla cadastrada ou, em branco, a automática do nome.
    getSiglaPreview() {
      return (this.dadosLoja.sigla || '').trim() || this.getSiglaAutomatica();
    }

    // Sigla gerada a partir do nome da loja.
    getSiglaAutomatica() {
      return this.lojaService.sigla((this.dadosLoja.nome || '').trim());
    }

    // Volta fonte e tamanho do texto aos padrões.
    restaurarFonte() {
      this.dadosLoja = Object.assign({}, this.dadosLoja, {
        fonte: this.lojaService.fontePadrao,
        tamanhoFonte: this.lojaService.tamanhoFonte.padrao
      });
      this.atualizarFonte();
    }

    // Só a prévia muda; a página toda troca de fonte depois de salvar.
    atualizarFonte() {
      this.lojaService.carregarFonte(this.dadosLoja.fonte);
      this.previewFonte = {
        'font-family': this.lojaService.familia(this.dadosLoja.fonte),
        'font-size': this.dadosLoja.tamanhoFonte + 'px'
      };
    }

    // Volta a cor principal ao padrão.
    restaurarCor() {
      this.dadosLoja = Object.assign({}, this.dadosLoja, { corPrincipal: this.lojaService.corPadrao });
      this.atualizarCor();
    }

    // A prévia usa tons calculados como no base.css (color-mix), sem mudar o resto da página antes de salvar.
    // Os fundos que seguem a cor principal mudam junto.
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
      this.atualizarFundos();
    }

    // Campo booleano/numérico ausente na loja (registro antigo) fica com o padrão.
    valorOuPadrao(valor, padrao) {
      if (valor === undefined || valor === null) {
        return padrao;
      }
      return valor;
    }

    // Percentual com vírgula para a tela ("3,5").
    formatarPercentual(valor) {
      return String(Number(valor) || 0).replace('.', ',');
    }

    // Liga ou desliga o fundo que segue a cor principal e atualiza a prévia.
    alternarSeguirFundo(campo) {
      this.dadosLoja = Object.assign({}, this.dadosLoja, { ['seguir' + campo]: !this.dadosLoja['seguir' + campo] });
      this.atualizarFundos();
    }

    // Volta os fundos da página, cards e menus ao padrão.
    restaurarFundos() {
      const padrao = {};
      FUNDOS.forEach((fundo) => {
        padrao['cor' + fundo.campo] = '#ffffff';
        padrao['seguir' + fundo.campo] = fundo.seguir;
        padrao['percentual' + fundo.campo] = fundo.percentual;
      });
      this.dadosLoja = Object.assign({}, this.dadosLoja, padrao);
      this.atualizarFundos();
    }

    // Cor final de cada fundo para as amostras e a prévia (com a cor principal ainda não salva).
    atualizarFundos() {
      const previa = {};
      FUNDOS.forEach((fundo) => {
        previa[fundo.campo] = this.lojaService.fundo(this.dadosLoja.corPrincipal, this.dadosLoja['cor' + fundo.campo],
          this.dadosLoja['seguir' + fundo.campo], this.dadosLoja['percentual' + fundo.campo]);
      });
      this.previewFundos = previa;
    }

    // Indica se a identidade tem mudança não salva.
    isLojaAlterada() {
      if (!this.loja) {
        return true;
      }
      return this.dadosLoja.logo !== null
        || this.dadosLoja.removerLogo
        || this.dadosLoja.nome !== (this.loja.nome || '')
        || this.dadosLoja.sigla !== (this.loja.siglaPersonalizada || '')
        || this.dadosLoja.textoRodape !== (this.loja.textoRodape || '')
        || this.dadosLoja.corPrincipal !== this.loja.corPrincipal
        || FUNDOS.some((fundo) => ['cor', 'seguir', 'percentual'].some((campo) => {
          return this.dadosLoja[campo + fundo.campo] !== this.valorOuPadrao(this.loja[campo + fundo.campo], this.dadosLoja[campo + fundo.campo]);
        }))
        || this.dadosLoja.fonte !== this.loja.fonte
        || this.dadosLoja.tamanhoFonte !== this.loja.tamanhoFonte;
    }

    // Envia a identidade (com a logo) ao container, que grava e avisa por toast.
    salvarLoja() {
      if (this.salvandoLoja || !this.isLojaAlterada()) {
        return;
      }
      const dados = Object.assign({}, this.dadosLoja, {
        nome: (this.dadosLoja.nome || '').trim(),
        sigla: (this.dadosLoja.sigla || '').trim(),
        textoRodape: (this.dadosLoja.textoRodape || '').trim()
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
        this.filtros = { busca: loja.filtroBusca, tamanho: loja.filtroTamanho, modelagem: loja.filtroModelagem, categoria: loja.filtroCategoria, cor: loja.filtroCor,
          ordem: loja.filtroOrdem, preco: loja.filtroPreco };
      } else {
        this.filtros = Object.assign({}, this.lojaService.marca.filtros);
      }
      this.previewSelecao = { tamanho: '', modelagem: '', categoria: '', cores: [], ordem: '', precoMax: null };
    }

    // Os toggles trocam o objeto inteiro para o <app-filtros> da prévia receber a mudança ($onChanges).
    alternarFiltro(campo) {
      this.filtros = Object.assign({}, this.filtros, { [campo]: !this.filtros[campo] });
    }

    // A prévia funciona como no catálogo: clicar seleciona, sem filtrar nada.
    previewTamanho(tamanho) {
      this.previewSelecao = Object.assign({}, this.previewSelecao, { tamanho: tamanho });
    }

    // Escolhe a modelagem na prévia dos filtros.
    previewModelagem(modelagem) {
      this.previewSelecao = Object.assign({}, this.previewSelecao, { modelagem: modelagem });
    }

    // Escolhe a categoria na prévia dos filtros.
    previewCategoria(categoria) {
      this.previewSelecao = Object.assign({}, this.previewSelecao, { categoria: categoria });
    }

    // Escolhe a ordenação na prévia dos filtros.
    previewOrdem(ordem) {
      this.previewSelecao = Object.assign({}, this.previewSelecao, { ordem: ordem });
    }

    // Define o preço máximo na prévia dos filtros.
    previewPreco(max) {
      this.previewSelecao = Object.assign({}, this.previewSelecao, { precoMax: max });
    }

    // Marca ou desmarca uma cor na prévia dos filtros.
    previewCor(nome) {
      const cores = this.previewSelecao.cores;
      let novas = cores.concat([nome]);
      if (cores.indexOf(nome) > -1) {
        novas = cores.filter((cor) => cor !== nome);
      }
      this.previewSelecao = Object.assign({}, this.previewSelecao, { cores: novas });
    }

    // Indica se algum filtro está ligado no catálogo.
    temFiltroVisivel() {
      return this.filtros.tamanho || this.filtros.modelagem || this.filtros.categoria || this.filtros.cor || this.filtros.ordem || this.filtros.preco;
    }

    // Indica se os filtros têm mudança não salva.
    isFiltrosAlterados() {
      if (!this.loja) {
        return true;
      }
      return this.filtros.busca !== this.loja.filtroBusca
        || this.filtros.tamanho !== this.loja.filtroTamanho
        || this.filtros.modelagem !== this.loja.filtroModelagem
        || this.filtros.categoria !== this.loja.filtroCategoria
        || this.filtros.cor !== this.loja.filtroCor
        || this.filtros.ordem !== this.loja.filtroOrdem
        || this.filtros.preco !== this.loja.filtroPreco;
    }

    // Envia quais filtros aparecem no catálogo e avisa por toast.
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

    // Redes sociais: número do WhatsApp, @ do Instagram e as duas mensagens do WhatsApp (botão flutuante e modal do produto).

    // Volta o formulário das redes sociais ao que está salvo.
    descartarRedes() {
      const loja = this.loja || {};
      this.dadosRedes = {
        whatsapp: loja.whatsapp || null,
        instagram: loja.instagram || '',
        mensagemFlutuante: loja.mensagemFlutuante || MENSAGEM_FLUTUANTE_PADRAO,
        mensagemProduto: loja.mensagemProduto || this.lojaService.modalPadrao.mensagemProduto
      };
      this.atualizarExemploMensagem();
    }

    // Indica se as redes sociais têm mudança não salva.
    isRedesAlterado() {
      if (!this.loja) {
        return true;
      }
      return (this.dadosRedes.whatsapp || null) !== (this.loja.whatsapp || null)
        || (this.dadosRedes.instagram || '') !== (this.loja.instagram || '')
        || this.dadosRedes.mensagemFlutuante !== this.loja.mensagemFlutuante
        || this.dadosRedes.mensagemProduto !== this.loja.mensagemProduto;
    }

    // Envia WhatsApp, Instagram e mensagens ao container, que grava e avisa por toast.
    salvarRedes() {
      if (this.salvandoRedes || !this.isRedesAlterado()) {
        return;
      }
      const dados = {
        whatsapp: this.dadosRedes.whatsapp || null,
        instagram: (this.dadosRedes.instagram || '').trim().replace(/^@/, '').toLowerCase() || null,
        mensagemFlutuante: (this.dadosRedes.mensagemFlutuante || '').trim(),
        mensagemProduto: (this.dadosRedes.mensagemProduto || '').trim()
      };
      if (dados.whatsapp && !/^\d{12,13}$/.test(dados.whatsapp)) {
        this.onAviso({ tipo: 'erro', texto: 'Informe o número com DDI e DDD, ex.: +55 (47) 99999-9999.' });
        return;
      }
      if (dados.instagram && !/^[a-z0-9._]{1,30}$/.test(dados.instagram)) {
        this.onAviso({ tipo: 'erro', texto: 'Informe o @ do Instagram só com letras, números, ponto e sublinhado.' });
        return;
      }
      if (!dados.mensagemFlutuante) {
        this.onAviso({ tipo: 'erro', texto: 'Preencha a frase do botão flutuante.' });
        return;
      }
      if (!dados.mensagemProduto) {
        this.onAviso({ tipo: 'erro', texto: 'Preencha a mensagem do botão do WhatsApp no detalhe do produto.' });
        return;
      }
      this.salvandoRedes = true;
      this.$q.when(this.onSalvarRedes({ dados: dados }))
        .catch(angular.noop)
        .finally(() => {
          this.salvandoRedes = false;
        });
    }

    // Dados legais: razão social, CPF ou CNPJ, endereço e contato (rodapé, e-mails e página de contato). Tudo é opcional; com o
    // documento, a razão social é obrigatória.

    // Volta o formulário dos dados legais ao que está salvo.
    descartarLegais() {
      const loja = this.loja || {};
      this.dadosLegais = {
        razaoSocial: loja.razaoSocial || '',
        documento: loja.documento || null,
        cep: loja.cep || null,
        logradouro: loja.logradouro || '',
        numero: loja.numero || '',
        complemento: loja.complemento || '',
        bairro: loja.bairro || '',
        cidade: loja.cidade || '',
        uf: loja.uf || '',
        emailContato: loja.emailContato || '',
        telefoneContato: loja.telefoneContato || null
      };
      // Exibição (sim/não): sem a loja carregada, tudo ligado, como no padrão.
      CAMPOS_EXIBICAO.forEach((campo) => {
        this.dadosLegais[campo] = loja[campo] !== false;
      });
    }

    // Indica se os dados legais têm mudança não salva.
    isLegaisAlterado() {
      if (!this.loja) {
        return true;
      }
      const dados = this.dadosLegais;
      const loja = this.loja;
      return ['razaoSocial', 'documento', 'cep', 'logradouro', 'numero', 'complemento', 'bairro', 'cidade', 'uf', 'emailContato', 'telefoneContato']
        .some((campo) => (dados[campo] || '') !== (loja[campo] || ''))
        || CAMPOS_EXIBICAO.some((campo) => dados[campo] !== (loja[campo] !== false));
    }

    // Preenche rua, bairro, cidade e UF pelo CEP (ViaCEP, pelo servidor); número e complemento continuam com quem digita.
    buscarCepLegal() {
      const cep = this.dadosLegais.cep;
      if (!cep || cep.length !== 8) {
        this.onAviso({ tipo: 'erro', texto: 'Informe um CEP válido, com 8 números.' });
        return;
      }
      this.buscandoCep = true;
      this.freteService.buscarCep(cep)
        .then((achado) => {
          if (this.dadosLegais.cep !== cep) {
            return;
          }
          this.dadosLegais = Object.assign({}, this.dadosLegais, {
            logradouro: achado.logradouro || this.dadosLegais.logradouro,
            bairro: achado.bairro || this.dadosLegais.bairro,
            cidade: achado.cidade || this.dadosLegais.cidade,
            uf: achado.uf || this.dadosLegais.uf
          });
        })
        .catch((resposta) => this.onAviso({ tipo: 'erro', texto: this.api.mensagemErro(resposta) }))
        .finally(() => {
          this.buscandoCep = false;
        });
    }

    // Envia os dados legais ao container, que grava e avisa por toast.
    salvarLegais() {
      if (this.salvandoLegais || !this.isLegaisAlterado()) {
        return;
      }
      const dados = {};
      ['razaoSocial', 'logradouro', 'numero', 'complemento', 'bairro', 'cidade', 'emailContato'].forEach((campo) => {
        dados[campo] = (this.dadosLegais[campo] || '').trim();
      });
      dados.documento = this.dadosLegais.documento || '';
      dados.cep = this.dadosLegais.cep || '';
      dados.uf = this.dadosLegais.uf || '';
      dados.telefoneContato = this.dadosLegais.telefoneContato || '';
      CAMPOS_EXIBICAO.forEach((campo) => {
        dados[campo] = this.dadosLegais[campo] === true;
      });
      if (dados.documento && dados.documento.length !== 11 && dados.documento.length !== 14) {
        this.onAviso({ tipo: 'erro', texto: 'Informe o CPF com 11 números ou o CNPJ com 14.' });
        return;
      }
      if (dados.documento && !dados.razaoSocial) {
        this.onAviso({ tipo: 'erro', texto: 'Informe a razão social (para CPF, o nome do responsável).' });
        return;
      }
      if (dados.cep && dados.cep.length !== 8) {
        this.onAviso({ tipo: 'erro', texto: 'Informe um CEP válido, com 8 números.' });
        return;
      }
      if (dados.emailContato && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(dados.emailContato)) {
        this.onAviso({ tipo: 'erro', texto: 'Informe um e-mail de contato válido.' });
        return;
      }
      if (dados.telefoneContato && !/^[0-9]{12,13}$/.test(dados.telefoneContato)) {
        this.onAviso({ tipo: 'erro', texto: 'Informe o telefone com DDI e DDD, ex.: +55 (47) 99999-9999.' });
        return;
      }
      this.salvandoLegais = true;
      this.$q.when(this.onSalvarLegais({ dados: dados }))
        .catch(angular.noop)
        .finally(() => {
          this.salvandoLegais = false;
        });
    }

    // Coloca a variável no fim da mensagem do modal (com espaço antes, se preciso).
    inserirVariavel(variavel) {
      const texto = this.dadosRedes.mensagemProduto || '';
      let separador = '';
      if (texto && !/\s$/.test(texto)) {
        separador = ' ';
      }
      this.dadosRedes = Object.assign({}, this.dadosRedes, { mensagemProduto: texto + separador + variavel });
      this.atualizarExemploMensagem();
    }

    // Atualiza o exemplo da mensagem do WhatsApp com as variáveis trocadas.
    atualizarExemploMensagem() {
      this.exemploMensagem = this.lojaService.montarMensagemProduto(this.dadosRedes.mensagemProduto, {
        produto: PRODUTO_EXEMPLO.nome,
        cor: 'Preto',
        tamanho: 'M',
        modelagem: PRODUTO_EXEMPLO.modelagem
      });
    }

    // Card do produto no catálogo

    // Volta o formulário do card do produto ao que está salvo.
    descartarCard() {
      this.card = this.lojaService.card(this.loja);
    }

    // Volta todas as opções do card ao padrão; só grava ao salvar.
    restaurarCard() {
      this.card = Object.assign({}, this.lojaService.cardPadrao);
    }

    // Toggles, texto e canto trocam o objeto inteiro para os cards da prévia receberem a mudança ($onChanges).
    alternarCard(campo) {
      this.card = Object.assign({}, this.card, { [campo]: !this.card[campo] });
    }

    // Atualiza a prévia do card do produto.
    atualizarCard() {
      this.card = Object.assign({}, this.card);
    }

    // Escolhe o canto do selo de oferta no card.
    escolherPosicaoOferta(posicao) {
      this.card = Object.assign({}, this.card, { posicaoOferta: posicao });
    }

    // Indica se o card do produto tem mudança não salva.
    isCardAlterado() {
      if (!this.loja) {
        return true;
      }
      const salvo = this.lojaService.card(this.loja);
      return Object.keys(salvo).some((campo) => this.card[campo] !== salvo[campo]);
    }

    // Produtos de exemplo com as cores e os tamanhos cadastrados (até 3 cores e 4 tamanhos); o último tamanho fica
    // sem estoque para mostrar o tamanho riscado.
    montarPreviaCard() {
      let tamanhos = this.previewOpcoes.tamanhos.slice(0, 4);
      if (!tamanhos.length) {
        tamanhos = TAMANHOS_EXEMPLO;
      }
      let cores = this.previewOpcoes.cores.slice(0, 3);
      if (!cores.length) {
        cores = CORES_EXEMPLO;
      }
      this.produtosCardPrevia = PRODUTOS_CARD_EXEMPLO.map((exemplo) => {
        const comEstoque = tamanhos.filter((tamanho, indice) => tamanhos.length === 1 || indice < tamanhos.length - 1);
        const porCor = Math.max(1, Math.floor(exemplo.estoque / cores.length));
        return Object.assign({}, exemplo, {
          status: 'ativo',
          imagens: [],
          tamanhos: tamanhos,
          estoqueTotal: exemplo.estoque,
          cores: cores.map((cor) => {
            const estoque = {};
            tamanhos.forEach((tamanho) => {
              estoque[tamanho] = 0;
            });
            estoque[comEstoque[0]] = porCor;
            comEstoque.slice(1).forEach((tamanho) => {
              estoque[tamanho] = exemplo.estoque > 1 ? 1 : 0;
            });
            return { nome: cor.nome, hex: cor.hex, estoque: estoque };
          })
        });
      });
    }

    // Envia as opções do card do produto ao container, que grava e avisa por toast.
    salvarCard() {
      if (this.salvandoCard || !this.isCardAlterado()) {
        return;
      }
      const card = Object.assign({}, this.card, { textoOferta: (this.card.textoOferta || '').trim() });
      if (!card.textoOferta) {
        this.onAviso({ tipo: 'erro', texto: 'Preencha o texto do selo de oferta, mesmo que fique desligado.' });
        return;
      }
      this.salvandoCard = true;
      this.$q.when(this.onSalvarCard({ card: card }))
        .catch(angular.noop)
        .finally(() => {
          this.salvandoCard = false;
        });
    }

    // Modal do produto (a mensagem do botão do WhatsApp fica em Redes sociais)

    // Volta o formulário dos detalhes do produto ao que está salvo.
    descartarModal() {
      this.modal = this.lojaService.modal(this.loja);
    }

    // Volta as opções e frases do modal ao padrão; só grava ao salvar. A mensagem do WhatsApp não muda (é de Redes sociais).
    restaurarModal() {
      this.modal = Object.assign({}, this.lojaService.modalPadrao);
    }

    // Liga ou desliga uma informação dos detalhes do produto na prévia.
    alternarModal(campo) {
      this.modal = Object.assign({}, this.modal, { [campo]: !this.modal[campo] });
    }

    // Atualiza a prévia dos detalhes do produto.
    atualizarModal() {
      this.modal = Object.assign({}, this.modal);
    }

    // Indica se os detalhes do produto têm mudança não salva.
    isModalAlterado() {
      if (!this.loja) {
        return true;
      }
      const salvo = this.lojaService.modal(this.loja);
      return Object.keys(salvo).some((campo) => campo !== 'mensagemProduto' && this.modal[campo] !== salvo[campo]);
    }

    // Abre o modal de verdade com o produto de exemplo, usando a configuração ainda não salva. Grade e cores vêm das
    // cadastradas (até 4 tamanhos e 3 cores); o último tamanho fica sem estoque para mostrar o botão desabilitado.
    verPreviaModal() {
      let tamanhos = this.previewOpcoes.tamanhos.slice(0, 4);
      if (!tamanhos.length) {
        tamanhos = TAMANHOS_EXEMPLO;
      }
      let cores = this.previewOpcoes.cores.slice(0, 3);
      if (!cores.length) {
        cores = CORES_EXEMPLO;
      }
      const ultimo = tamanhos.length - 1;
      // A prévia usa as opções do modal e a mensagem ainda não salva de Redes sociais.
      this.modalPrevia = Object.assign({}, this.modal, { mensagemProduto: this.dadosRedes.mensagemProduto });
      this.produtoPrevia =Object.assign({}, PRODUTO_EXEMPLO, {
        tamanhos: tamanhos,
        cores: cores.map((cor) => {
          const estoque = {};
          tamanhos.forEach((tamanho, indice) => {
            estoque[tamanho] = indice === ultimo && tamanhos.length > 1 ? 0 : 5;
          });
          return { nome: cor.nome, hex: cor.hex, estoque: estoque };
        })
      });
    }

    // Fecha a prévia dos detalhes do produto.
    fecharPreviaModal() {
      this.produtoPrevia = null;
    }

    // Envia as opções dos detalhes do produto ao container, que grava e avisa por toast.
    salvarModal() {
      if (this.salvandoModal || !this.isModalAlterado()) {
        return;
      }
      const modal = Object.assign({}, this.modal);
      const vazia = FRASES_MODAL.find((frase) => {
        modal[frase.texto] = (modal[frase.texto] || '').trim();
        return !modal[frase.texto];
      });
      if (vazia) {
        this.onAviso({ tipo: 'erro', texto: 'Preencha o texto de "' + vazia.rotulo + '", mesmo que fique desligado.' });
        return;
      }
      this.salvandoModal = true;
      this.$q.when(this.onSalvarModal({ modal: modal }))
        .catch(angular.noop)
        .finally(() => {
          this.salvandoModal = false;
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

    // A cor que segue a principal usa a cor salva da loja (a mesma que o catálogo usa).
    atualizarEstilos() {
      this.estilos = this.bannerService.estilos(this.rascunho);
      const principal = this.lojaService.corAtual();
      const previa = {};
      CORES_BANNER.forEach((cor) => {
        previa[cor.campo] = this.lojaService.fundo(principal, this.rascunho['cor' + cor.campo],
          this.rascunho['seguir' + cor.campo], this.rascunho['percentual' + cor.campo]);
      });
      this.previewCoresBanner = previa;
    }

    // Liga ou desliga a cor do banner que segue a cor principal.
    alternarSeguirBanner(campo) {
      this.rascunho = Object.assign({}, this.rascunho, { ['seguir' + campo]: !this.rascunho['seguir' + campo] });
      this.atualizarEstilos();
    }

    // Indica se o banner tem mudança não salva.
    isBannerAlterado() {
      if (!this.banner) {
        return true;
      }
      return CAMPOS.some((campo) => this.rascunho[campo] !== this.banner[campo]);
    }

    // Envia o banner ao container, que grava e avisa por toast.
    salvarBanner() {
      if (this.salvandoBanner || !this.isBannerAlterado()) {
        return;
      }
      // Quebra de linha colada vira espaço: no catálogo o texto é corrido.
      const limpar = (texto) => (texto || '').replace(/\s*[\r\n]+\s*/g, ' ').trim();
      const banner = Object.assign({}, this.rascunho, {
        etiqueta: limpar(this.rascunho.etiqueta),
        titulo: limpar(this.rascunho.titulo),
        texto: limpar(this.rascunho.texto)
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
