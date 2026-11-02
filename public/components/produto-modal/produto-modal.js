(() => {
  'use strict';

  angular
    .module('luci.produto-modal', ['luci.core'])
    .component('appProdutoModal', {
      templateUrl: '/public/components/produto-modal/produto-modal.html',
      bindings: {
        produto: '<',
        tamanhos: '<',
        filtros: '<',
        onFechar: '&',
        onAviso: '&'
      },
      controller: 'ProdutoModalController'
    });

  class ProdutoModalController {

    static get $inject() {
      return ['$element', '$scope', 'CatalogoService', 'CATALOGO_CONFIG'];
    }

    constructor($element, $scope, CatalogoService, config) {
      this.$element = $element;
      this.$scope = $scope;
      this.catalogoService = CatalogoService;
      this.config = config;

      this.elementoModal = null;
      this.modal = null;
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

    // Sem número configurado (WHATSAPP do config.php) o link não abre e o visitante é avisado.
    consultar(evento) {
      if (!this.config.whatsapp) {
        evento.preventDefault();
        this.onAviso({ tipo: 'erro', texto: 'WhatsApp indisponível no momento. Tente novamente mais tarde.' });
      }
    }

    atualizar() {
      const cor = this.corSelecionada;
      const disponiveis = (this.tamanhos || []).filter((tamanho) => this.qtd(tamanho) > 0).length;

      this.textoEstoque = 'Selecione uma cor.';
      if (cor) {
        const rotulo = disponiveis === 1 ? 'tamanho disponível' : 'tamanhos disponíveis';
        this.textoEstoque = `${disponiveis} ${rotulo} na cor ${cor.nome}.`;
      }

      let mensagem = 'Olá! Tenho interesse no produto ' + this.produto.nome;
      if (cor) {
        mensagem += ', cor ' + cor.nome;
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
