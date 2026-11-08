(() => {
  'use strict';

  angular
    .module('luci.catalogo', ['luci.core', 'luci.toast'])
    .component('appCatalogo', {
      templateUrl: '/public/components/catalogo/catalogo.html',
      controller: 'CatalogoController'
    });

  class CatalogoController {

    static get $inject() {
      return ['$element', '$q', 'ApiService', 'CatalogoService', 'SacolaService', 'BannerService', 'LojaService', 'CATALOGO_CONFIG', 'LOJA'];
    }

    constructor($element, $q, ApiService, CatalogoService, SacolaService, BannerService, LojaService, config, LOJA) {
      this.$element = $element;
      this.$q = $q;
      this.api = ApiService;
      this.catalogoService = CatalogoService;
      this.sacolaService = SacolaService;
      this.bannerService = BannerService;
      this.lojaService = LojaService;
      this.config = config;
      this.exibirModal = LojaService.modalPadrao;
      // O card já vem configurado na página (meta "loja"), para não mudar depois que o catálogo aparece.
      this.exibirCard = LojaService.cardDaPagina();

      this.banner = null;
      this.tamanhos = [];
      this.tamanhosDisponiveis = [];
      this.carregando = true;
      this.erroCarregar = false;
      this.produtos = [];
      this.coresDisponiveis = [];
      this.modelagensDisponiveis = [];
      this.exibirFiltros = LOJA.filtros;

      this.filtros = { termo: '', cores: [], tamanho: '', modelagem: '' };

      this.pagina = 1;
      this.totalPaginas = 1;
      this.filtrados = [];
      this.itensPagina = [];
      this.sugestoes = [];
      this.produtoAtivo = null;
      this.notificacao = null;
      this.quantidadeSacola = 0;
      this.adicionando = false;
    }

    $onInit() {
      // Sem banner ou com erro, a vitrine só não mostra o bloco.
      this.bannerService.obter().then((banner) => {
        this.banner = banner;
      }).catch(angular.noop);

      // Sem a configuração (erro), o modal do produto fica no padrão.
      this.lojaService.obter().then((loja) => {
        this.exibirModal = this.lojaService.modal(loja);
      }).catch(angular.noop);

      // Contagem do ícone da sacola; sem cookie o servidor só devolve a lista vazia.
      this.sacolaService.listar().then((itens) => {
        this.quantidadeSacola = this.sacolaService.contar(itens);
      }).catch(angular.noop);

      this.$q.all([this.catalogoService.listar(), this.catalogoService.tamanhos()])
        .then((respostas) => {
          const lista = respostas[0];
          this.tamanhos = respostas[1];
          this.tamanhosDisponiveis = this.catalogoService.tamanhosDoCatalogo(lista, this.tamanhos);
          this.produtos = lista;
          this.coresDisponiveis = this.catalogoService.coresDoCatalogo(lista);
          this.modelagensDisponiveis = this.catalogoService.modelagensDoCatalogo(lista);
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

    definirFiltros(parcial) {
      this.filtros = Object.assign({}, this.filtros, parcial);
      this.pagina = 1;
      this.atualizar();
    }

    buscar(termo) {
      this.definirFiltros({ termo: termo });
    }

    alternarCor(nome) {
      const cores = this.filtros.cores;
      if (cores.indexOf(nome) > -1) {
        this.definirFiltros({ cores: cores.filter((cor) => cor !== nome) });
      } else {
        this.definirFiltros({ cores: [...cores, nome] });
      }
    }

    escolherTamanho(tamanho) {
      this.definirFiltros({ tamanho: tamanho });
    }

    escolherModelagem(modelagem) {
      this.definirFiltros({ modelagem: modelagem });
    }

    limpar() {
      this.definirFiltros({ termo: '', cores: [], tamanho: '', modelagem: '' });
    }

    temFiltros() {
      const exibir = this.exibirFiltros;
      return exibir.tamanho || exibir.modelagem || exibir.cor;
    }

    atualizar() {
      const porPagina = this.config.porPagina;
      this.filtrados = this.catalogoService.filtrar(this.produtos, this.filtros);
      this.totalPaginas = Math.max(1, Math.ceil(this.filtrados.length / porPagina));
      this.pagina = Math.min(this.pagina, this.totalPaginas);

      const inicio = (this.pagina - 1) * porPagina;
      this.itensPagina = this.filtrados.slice(inicio, inicio + porPagina);
      this.sugestoes = [];
      if (!this.filtrados.length) {
        this.sugestoes = this.catalogoService.sugestoes(this.produtos, this.filtrados, 3);
      }
    }

    irParaPagina(numero) {
      this.pagina = numero;
      this.atualizar();

      const vitrine = this.$element[0].querySelector('#vitrine');
      if (vitrine) {
        vitrine.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    }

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

    abrirProduto(produto) {
      this.produtoAtivo = produto;
    }

    fecharProduto() {
      this.produtoAtivo = null;
    }

    // Quantidade acima do estoque ou produto indisponível voltam como 422 e a mensagem do servidor vai para o toast.
    adicionarASacola(idVariacao, quantidade) {
      if (this.adicionando) {
        return;
      }
      this.adicionando = true;
      this.sacolaService.adicionar(idVariacao, quantidade)
        .then((itens) => {
          this.quantidadeSacola = this.sacolaService.contar(itens);
          this.avisar('Produto adicionado à sacola.', 'sucesso');
        })
        .catch((resposta) => {
          // 422 (estoque, produto indisponível) é orientação ao comprador; falha técnica continua como erro
          const tipo = resposta && resposta.status === 422 ? 'aviso' : 'erro';
          this.avisar(this.api.mensagemErro(resposta), tipo);
        })
        .finally(() => {
          this.adicionando = false;
        });
    }

  }

  angular
    .module('luci.catalogo')
    .controller('CatalogoController', CatalogoController);
})();
