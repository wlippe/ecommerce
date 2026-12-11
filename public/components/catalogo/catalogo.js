(() => {
  'use strict';

  angular
    .module('luci.catalogo', ['luci.core', 'luci.toast'])
    .component('appCatalogo', {
      templateUrl: '/public/components/catalogo/catalogo.html',
      controller: 'CatalogoController'
    });

  class CatalogoController {

    // Serviços injetados no controller.
    static get $inject() {
      return ['$element', '$q', '$window', 'CatalogoService', 'CarrinhoService', 'BannerService', 'LojaService', 'CATALOGO_CONFIG', 'LOJA'];
    }

    // Começa carregando, sem produtos e com os filtros vazios.
    constructor($element, $q, $window, CatalogoService, CarrinhoService, BannerService, LojaService, config, LOJA) {
      this.$element = $element;
      this.loja = LOJA;
      this.$q = $q;
      this.$window = $window;
      this.catalogoService = CatalogoService;
      this.carrinhoService = CarrinhoService;
      this.bannerService = BannerService;
      this.config = config;
      // O card já vem configurado na página (meta "loja"), para não mudar depois que o catálogo aparece.
      this.exibirCard = LojaService.cardDaPagina();

      this.banner = null;
      this.secoes = [];
      this.tamanhos = [];
      this.tamanhosDisponiveis = [];
      this.carregando = true;
      this.erroCarregar = false;
      this.produtos = [];
      this.coresDisponiveis = [];
      this.modelagensDisponiveis = [];
      this.categoriasDisponiveis = [];
      // F03: sem "categorias" o filtro de categoria some, seja qual for o ajuste de Personalizar site.
      this.exibirFiltros = Object.assign({}, LOJA.filtros, { categoria: LOJA.filtros.categoria && LOJA.temFuncionalidade('categorias') });
      this.faixaPreco = null;

      this.filtros = this.catalogoService.filtrosVazios();
      this.ordens = this.catalogoService.ordens;
      this.filtrosAtivos = false;

      this.pagina = 1;
      this.totalPaginas = 1;
      this.filtrados = [];
      this.itensPagina = [];
      this.sugestoes = [];
      this.notificacao = null;
      this.quantidadeCarrinho = 0;
    }

    // Lê filtros e página do endereço e carrega banner, seções, carrinho, categorias, tamanhos e produtos.
    $onInit() {
      // Filtros e página do endereço (link copiado ou volta da página do produto); as opções são conferidas depois de carregar.
      const doEndereco = this.catalogoService.lerUrl(this.$window.location.search);
      this.filtros = doEndereco.filtros;
      // Filtro desligado em Personalizar site não vale nem pelo endereço.
      if (!this.exibirFiltros.ordem) {
        this.filtros.ordem = '';
      }
      if (!this.exibirFiltros.preco) {
        this.filtros.precoMax = null;
      }
      this.pagina = doEndereco.pagina;

      // Vindo da exclusão da conta (?conta=excluida): avisa e tira o parâmetro do endereço.
      if (new URLSearchParams(this.$window.location.search).get('conta') === 'excluida') {
        this.avisar('Sua conta foi excluída.', 'sucesso');
        this.$window.history.replaceState(null, '', this.$window.location.pathname);
      }

      // Sem banner ou com erro, a vitrine só não mostra o bloco.
      this.bannerService.obter().then((banner) => {
        this.banner = banner;
      }).catch(angular.noop);

      // Seções da home (E42); com erro ou sem seções, a vitrine é só a lista.
      if (this.loja.temFuncionalidade('home')) {
        this.catalogoService.secoes().then((secoes) => {
          this.secoes = secoes;
        }).catch(angular.noop);
      }

      // Contagem do ícone do carrinho; sem cookie o servidor só devolve a lista vazia.
      this.carrinhoService.listar().then((itens) => {
        this.quantidadeCarrinho = this.carrinhoService.contar(itens);
      }).catch(angular.noop);

      // Sem as categorias (erro), o filtro de categoria só fica vazio e o resto da vitrine segue.
      // F03: sem a funcionalidade "categorias" a API nem é chamada.
      let categorias = this.$q.resolve([]);
      if (this.loja.temFuncionalidade('categorias')) {
        categorias = this.catalogoService.categorias().catch(() => []);
      }
      this.$q.all([this.catalogoService.listar(), this.catalogoService.tamanhos(), categorias])
        .then((respostas) => {
          const lista = respostas[0];
          this.tamanhos = respostas[1];
          this.tamanhosDisponiveis = this.catalogoService.tamanhosDoCatalogo(lista, this.tamanhos);
          this.produtos = lista;
          this.coresDisponiveis = this.catalogoService.coresDoCatalogo(lista);
          this.modelagensDisponiveis = this.catalogoService.modelagensDoCatalogo(lista);
          this.categoriasDisponiveis = this.catalogoService.categoriasDoCatalogo(lista, respostas[2]);
          this.faixaPreco = this.catalogoService.faixaPreco(lista);
          // Preço do endereço no máximo da barra (ou sem barra) é o mesmo que sem filtro.
          if (!this.faixaPreco || (typeof this.filtros.precoMax === 'number' && this.filtros.precoMax >= this.faixaPreco.max)) {
            this.filtros.precoMax = null;
          }
          this.filtros = this.catalogoService.conferirOpcoes(this.filtros, {
            categorias: this.categoriasDisponiveis,
            modelagens: this.modelagensDisponiveis,
            tamanhos: this.tamanhosDisponiveis,
            cores: this.coresDisponiveis.map((cor) => cor.nome)
          });
          this.atualizar();
        })
        .catch(() => {
          this.erroCarregar = true;
          this.avisar('Não foi possível carregar os produtos. Recarregue a página.', 'erro');
        })
        .finally(() => {
          this.carregando = false;
        });
    }

    // Aplica os filtros novos, volta à página 1 e refiltra.
    definirFiltros(parcial) {
      this.filtros = Object.assign({}, this.filtros, parcial);
      this.pagina = 1;
      this.atualizar();
    }

    // Filtra pelo termo digitado.
    buscar(termo) {
      this.definirFiltros({ termo: termo });
    }

    // Marca ou desmarca a cor no filtro.
    alternarCor(nome) {
      const cores = this.filtros.cores;
      if (cores.indexOf(nome) > -1) {
        this.definirFiltros({ cores: cores.filter((cor) => cor !== nome) });
      } else {
        this.definirFiltros({ cores: [...cores, nome] });
      }
    }

    // Filtra pelo tamanho.
    escolherTamanho(tamanho) {
      this.definirFiltros({ tamanho: tamanho });
    }

    // Filtra pela modelagem.
    escolherModelagem(modelagem) {
      this.definirFiltros({ modelagem: modelagem });
    }

    // Filtra pela categoria.
    escolherCategoria(categoria) {
      this.definirFiltros({ categoria: categoria });
    }

    // Muda a ordenação da lista.
    escolherOrdem(ordem) {
      this.definirFiltros({ ordem: ordem });
    }

    // Filtra pelo preço máximo da barra.
    escolherPreco(max) {
      this.definirFiltros({ precoMax: max });
    }

    // Limpa os filtros e mantém a ordenação escolhida.
    limpar() {
      this.definirFiltros(Object.assign(this.catalogoService.filtrosVazios(), { ordem: this.filtros.ordem }));
    }

    // Refiltra os produtos, recalcula a paginação, grava o endereço e prepara as sugestões da lista vazia.
    atualizar() {
      const porPagina = this.config.porPagina;
      this.filtrados = this.catalogoService.filtrar(this.produtos, this.filtros);
      this.totalPaginas = Math.max(1, Math.ceil(this.filtrados.length / porPagina));
      this.pagina = Math.min(this.pagina, this.totalPaginas);

      const inicio = (this.pagina - 1) * porPagina;
      this.itensPagina = this.filtrados.slice(inicio, inicio + porPagina);
      this.filtrosAtivos = this.catalogoService.temFiltroAtivo(this.filtros);
      this.gravarUrl();
      this.sugestoes = [];
      if (!this.filtrados.length) {
        this.sugestoes = this.catalogoService.sugestoes(this.produtos, this.filtrados, 3);
      }
    }

    // Mantém o endereço igual ao estado da tela sem recarregar nem encher o histórico.
    gravarUrl() {
      try {
        const consulta = this.catalogoService.montarUrl(this.filtros, this.pagina);
        const destino = this.$window.location.pathname + (consulta ? '?' + consulta : '') + this.$window.location.hash;
        this.$window.history.replaceState(null, '', destino);
      } catch (erro) {
        // sem History API o catálogo funciona igual, só sem o endereço atualizado
      }
    }

    // Troca a página e rola até a vitrine.
    irParaPagina(numero) {
      this.pagina = numero;
      this.atualizar();

      const vitrine = this.$element[0].querySelector('#vitrine');
      if (vitrine) {
        vitrine.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    }

    // As seções da home só aparecem na primeira página e sem busca nem filtro (com filtro, só a lista).
    mostrarSecoes() {
      return this.secoes.length > 0 && !this.filtrosAtivos && this.pagina === 1;
    }

    // Texto de "N produtos encontrados" (ou carregando/erro).
    textoContagem() {
      if (this.carregando) {
        return 'Carregando…';
      }
      if (this.erroCarregar) {
        return 'Não foi possível carregar os produtos. Recarregue a página.';
      }
      const total = this.filtrados.length;
      return total + (total === 1 ? ' produto encontrado' : ' produtos encontrados');
    }

    // tipo: 'sucesso' ou 'erro' (cor do toast).
    avisar(texto, tipo) {
      this.notificacao = { tipo: tipo || 'erro', texto: texto };
    }

  }

  angular
    .module('luci.catalogo')
    .controller('CatalogoController', CatalogoController);
})();
