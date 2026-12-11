(() => {
  'use strict';

  // <app-produto-modal produto tamanhos filtros exibir on-fechar="fn()" on-aviso="fn(texto, tipo)">: detalhe do produto (hoje só na prévia de
  // Personalizar site; o botão do carrinho é só visual).
  // exibir: o que o modal mostra e as frases fixas (LojaService.modal); sem ele, o padrão.
  angular
    .module('luci.produto-modal', ['luci.core'])
    .component('appProdutoModal', {
      templateUrl: '/public/components/produto-modal/produto-modal.html',
      bindings: {
        produto: '<',
        tamanhos: '<',
        filtros: '<',
        exibir: '<',
        onFechar: '&',
        onAviso: '&'
      },
      controller: 'ProdutoModalController'
    });

  class ProdutoModalController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$element', '$scope', 'CatalogoService', 'LojaService', 'CATALOGO_CONFIG', 'LOJA'];
    }

    // Guarda os serviços e o estado inicial da prévia do detalhe do produto.
    constructor($element, $scope, CatalogoService, LojaService, config, LOJA) {
      this.$element = $element;
      this.$scope = $scope;
      this.catalogoService = CatalogoService;
      this.lojaService = LojaService;
      this.config = config;
      this.loja = LOJA;
      this.opcoes = LojaService.modalPadrao;

      this.elementoModal = null;
      this.modal = null;
      this.corSelecionada = null;
      this.tamanhoSelecionado = null;
      this.promo = false;
      this.link = '#';
      this.aoFechar = this.aoFechar.bind(this);
    }

    // Cria o modal do Bootstrap e escuta o fechamento dele.
    $postLink() {
      this.elementoModal = this.$element[0].querySelector('.modal');
      this.modal = bootstrap.Modal.getOrCreateInstance(this.elementoModal);
      this.elementoModal.addEventListener('hidden.bs.modal', this.aoFechar);
    }

    // Atualiza as opções de exibição e, com produto novo, reinicia a seleção e abre o modal.
    $onChanges(mudancas) {
      if (mudancas.exibir) {
        this.opcoes = this.exibir || this.lojaService.modalPadrao;
        if (this.produto) {
          this.atualizar();
        }
      }
      if (mudancas.produto && this.produto) {
        this.iniciar();
        if (this.modal) {
          this.modal.show();
        }
      }
    }

    // Remove o listener e destrói o modal do Bootstrap.
    $onDestroy() {
      if (this.elementoModal) {
        this.elementoModal.removeEventListener('hidden.bs.modal', this.aoFechar);
      }
      if (this.modal) {
        this.modal.dispose();
      }
    }

    // Avisa o container que o modal fechou, dentro do ciclo do Angular.
    aoFechar() {
      this.$scope.$applyAsync(() => this.onFechar());
    }

    // Escolhe a grade, a cor inicial (a do filtro, ou a com estoque) e o tamanho do filtro, se tiver estoque.
    iniciar() {
      const produto = this.produto;
      this.grade = this.catalogoService.gradeDoProduto(produto, this.tamanhos);
      const preferida = this.catalogoService.coresCorrespondentes(produto, this.filtros)[0];
      const comEstoque = produto.cores.find((cor) => this.estoqueCor(cor) > 0);

      this.promo = this.catalogoService.ehPromocao(produto);
      this.corSelecionada = preferida || comEstoque || produto.cores[0];

      const tamanhoFiltrado = this.filtros && this.filtros.tamanho;
      this.tamanhoSelecionado = null;
      if (tamanhoFiltrado && this.qtd(tamanhoFiltrado) > 0) {
        this.tamanhoSelecionado = tamanhoFiltrado;
      }

      this.atualizar();
    }

    // Estoque disponível somado de todos os tamanhos da cor.
    estoqueCor(cor) {
      return this.catalogoService.estoqueCor(cor);
    }

    // Disponível do tamanho na cor selecionada (0 sem cor).
    qtd(tamanho) {
      if (!this.corSelecionada) {
        return 0;
      }
      return this.corSelecionada.estoque[tamanho] || 0;
    }

    // Troca a cor e limpa o tamanho que ficou sem estoque nela.
    selecionarCor(cor) {
      this.corSelecionada = cor;
      if (this.tamanhoSelecionado && this.qtd(this.tamanhoSelecionado) <= 0) {
        this.tamanhoSelecionado = null;
      }
      this.atualizar();
    }

    // Guarda o tamanho escolhido e refaz o link do WhatsApp.
    selecionarTamanho(tamanho) {
      this.tamanhoSelecionado = tamanho;
      this.atualizar();
    }

    // Sem número configurado (Personalizar site, no painel) o link não abre e o visitante é avisado.
    consultar(evento) {
      if (!this.loja.whatsapp) {
        evento.preventDefault();
        this.onAviso({ tipo: 'erro', texto: 'WhatsApp indisponível no momento. Tente novamente mais tarde.' });
      }
    }

    // Refaz o link do WhatsApp com a mensagem do produto, cor e tamanho escolhidos.
    atualizar() {
      const cor = this.corSelecionada;
      let nomeCor = null;
      if (cor && this.opcoes.cores) {
        nomeCor = cor.nome;
      }
      let tamanho = null;
      if (this.tamanhoSelecionado && this.opcoes.tamanhos) {
        tamanho = this.tamanhoSelecionado;
      }
      const mensagem = this.lojaService.montarMensagemProduto(this.opcoes.mensagemProduto, {
        produto: this.produto.nome,
        cor: nomeCor,
        tamanho: tamanho,
        modelagem: this.produto.modelagem
      });
      this.link = 'https://wa.me/' + this.loja.whatsapp + '?text=' + encodeURIComponent(mensagem);
    }

  }

  angular
    .module('luci.produto-modal')
    .controller('ProdutoModalController', ProdutoModalController);
})();
