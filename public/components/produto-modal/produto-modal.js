(() => {
  'use strict';

  // <app-produto-modal produto tamanhos filtros exibir adicionando on-fechar="fn()" on-aviso="fn(texto, tipo)"
  // on-adicionar="fn(idVariacao, quantidade)">: detalhe do produto; adicionando deixa o botão do carrinho em "Adicionando…".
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
        adicionando: '<',
        onFechar: '&',
        onAviso: '&',
        onAdicionar: '&'
      },
      controller: 'ProdutoModalController'
    });

  class ProdutoModalController {

    static get $inject() {
      return ['$element', '$scope', 'CatalogoService', 'LojaService', 'CATALOGO_CONFIG', 'LOJA'];
    }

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

    $postLink() {
      this.elementoModal = this.$element[0].querySelector('.modal');
      this.modal = bootstrap.Modal.getOrCreateInstance(this.elementoModal);
      this.elementoModal.addEventListener('hidden.bs.modal', this.aoFechar);
    }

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

    $onDestroy() {
      if (this.elementoModal) {
        this.elementoModal.removeEventListener('hidden.bs.modal', this.aoFechar);
      }
      if (this.modal) {
        this.modal.dispose();
      }
    }

    aoFechar() {
      this.$scope.$applyAsync(() => this.onFechar());
    }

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

    estoqueCor(cor) {
      return this.catalogoService.estoqueCor(cor);
    }

    qtd(tamanho) {
      if (!this.corSelecionada) {
        return 0;
      }
      return this.corSelecionada.estoque[tamanho] || 0;
    }

    selecionarCor(cor) {
      this.corSelecionada = cor;
      if (this.tamanhoSelecionado && this.qtd(this.tamanhoSelecionado) <= 0) {
        this.tamanhoSelecionado = null;
      }
      this.atualizar();
    }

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

    // Só envia a variação escolhida na tela; se a personalização esconde cor ou tamanho, não há o que escolher e nada é enviado.
    adicionarAoCarrinho() {
      if (this.adicionando) {
        return;
      }
      if (!this.opcoes.cores || !this.opcoes.tamanhos) {
        this.onAviso({ tipo: 'erro', texto: 'Não é possível escolher cor e tamanho por aqui. Fale com a loja pelo WhatsApp.' });
        return;
      }
      const idVariacao = this.idVariacaoSelecionada();
      if (!idVariacao) {
        this.onAviso({ tipo: 'erro', texto: 'Escolha a cor e o tamanho para adicionar ao carrinho.' });
        return;
      }
      this.onAdicionar({ idVariacao: idVariacao, quantidade: 1 });
    }

    idVariacaoSelecionada() {
      const cor = this.corSelecionada;
      const tamanho = this.tamanhoSelecionado;
      if (!cor || !tamanho || !cor.variacoes || this.qtd(tamanho) <= 0) {
        return null;
      }
      return cor.variacoes[tamanho] || null;
    }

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
