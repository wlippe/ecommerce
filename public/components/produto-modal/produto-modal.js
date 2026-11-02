(() => {
  'use strict';

  angular
    .module('luci.produto-modal', ['luci.core'])
    .component('appProdutoModal', {
      templateUrl: '/public/components/produto-modal/produto-modal.html',
      bindings: {
        produto: '<',
        filtros: '<',
        onFechar: '&'
      },
      controller: 'ProdutoModalController'
    });

  class ProdutoModalController {

    static get $inject() {
      return ['$element', '$scope', 'ProdutosService', 'CATALOGO_CONFIG'];
    }

    constructor($element, $scope, ProdutosService, config) {
      this.$element = $element;
      this.$scope = $scope;
      this.produtosService = ProdutosService;
      this.config = config;

      this.elementoModal = null;
      this.modal = null;
      this.tamanhos = config.tamanhos;
      this.corSelecionada = null;
      this.tamanhoSelecionado = null;
      this.promo = false;
      this.textoEstoque = '';
      this.link = '#';
      this.aoFechar = this.aoFechar.bind(this);
    }

    $postLink() {
      this.elementoModal = this.$element[0].querySelector('.modal');
      this.modal = bootstrap.Modal.getOrCreateInstance(this.elementoModal);
      this.elementoModal.addEventListener('hidden.bs.modal', this.aoFechar);
    }

    $onChanges(mudancas) {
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
      const preferida = this.produtosService.coresCorrespondentes(produto, this.filtros)[0];
      const comEstoque = produto.colors.find((cor) => this.estoqueCor(cor) > 0);

      this.promo = this.produtosService.ehPromocao(produto);
      this.corSelecionada = preferida || comEstoque || produto.colors[0];

      const tamanhoFiltrado = this.filtros && this.filtros.tamanho;
      this.tamanhoSelecionado = null;
      if (tamanhoFiltrado && tamanhoFiltrado !== 'TODOS' && this.qtd(tamanhoFiltrado) > 0) {
        this.tamanhoSelecionado = tamanhoFiltrado;
      }

      this.atualizar();
    }

    estoqueCor(cor) {
      return this.produtosService.estoqueCor(cor);
    }

    qtd(tamanho) {
      if (!this.corSelecionada) {
        return 0;
      }
      return this.corSelecionada.stock[tamanho] || 0;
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

    atualizar() {
      const cor = this.corSelecionada;
      const disponiveis = this.config.tamanhos.filter((tamanho) => this.qtd(tamanho) > 0).length;

      this.textoEstoque = 'Selecione uma cor.';
      if (cor) {
        const rotulo = disponiveis === 1 ? 'tamanho disponível' : 'tamanhos disponíveis';
        this.textoEstoque = `${disponiveis} ${rotulo} na cor ${cor.name}.`;
      }

      let mensagem = 'Olá! Tenho interesse no produto ' + this.produto.name;
      if (cor) {
        mensagem += ', cor ' + cor.name;
      }
      if (this.tamanhoSelecionado) {
        mensagem += ', tamanho ' + this.tamanhoSelecionado;
      }
      mensagem += '.';

      this.link = 'https://wa.me/' + this.config.whatsapp + '?text=' + encodeURIComponent(mensagem);
    }

  }

  angular
    .module('luci.produto-modal')
    .controller('ProdutoModalController', ProdutoModalController);
})();
