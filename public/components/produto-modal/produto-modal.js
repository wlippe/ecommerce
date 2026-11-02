// <app-produto-modal produto="p" filtros="..." on-fechar="fn()">: detalhes do produto num modal Bootstrap.
// Abre sozinho quando `produto` recebe um valor e avisa o pai (onFechar) quando o modal termina de fechar.
(function () {
  'use strict';

  angular
    .module('luci.produto-modal', ['luci.core'])
    .component('appProdutoModal', {
      templateUrl: '/public/components/produto-modal/produto-modal.html',
      bindings: {
        produto: '<',    // produto aberto (null = fechado)
        filtros: '<',    // usado para já abrir na cor/tamanho que o usuário filtrou
        onFechar: '&'
      },
      controller: ProdutoModalController
    });

  ProdutoModalController.$inject = ['$element', '$scope', 'ProdutosService', 'CATALOGO_CONFIG'];
  function ProdutoModalController($element, $scope, ProdutosService, cfg) {
    var ctrl = this;
    var elementoModal = null;
    var modal = null;

    ctrl.tamanhos = cfg.tamanhos;
    ctrl.corSelecionada = null;
    ctrl.tamanhoSelecionado = null;
    ctrl.promo = false;
    ctrl.textoEstoque = '';
    ctrl.link = '#';

    ctrl.$postLink = function () {
      elementoModal = $element[0].querySelector('.modal');
      modal = bootstrap.Modal.getOrCreateInstance(elementoModal);
      elementoModal.addEventListener('hidden.bs.modal', aoFechar);
    };

    ctrl.$onChanges = function (mudancas) {
      if (mudancas.produto && ctrl.produto) {
        iniciar();
        if (modal) { modal.show(); }
      }
    };

    ctrl.$onDestroy = function () {
      if (elementoModal) { elementoModal.removeEventListener('hidden.bs.modal', aoFechar); }
      if (modal) { modal.dispose(); }
    };

    // Bootstrap fecha por conta própria (X, ESC, clique fora): o pai precisa ficar sabendo.
    function aoFechar() {
      $scope.$applyAsync(function () { ctrl.onFechar(); });
    }

    function iniciar() {
      var produto = ctrl.produto;
      var preferida = ProdutosService.coresCorrespondentes(produto, ctrl.filtros)[0];
      var comEstoque = produto.colors.filter(function (c) { return ProdutosService.estoqueCor(c) > 0; })[0];

      ctrl.promo = ProdutosService.ehPromocao(produto);
      ctrl.corSelecionada = preferida || comEstoque || produto.colors[0];

      var tamanhoFiltrado = ctrl.filtros && ctrl.filtros.tamanho;
      ctrl.tamanhoSelecionado = (tamanhoFiltrado && tamanhoFiltrado !== 'TODOS' && ctrl.qtd(tamanhoFiltrado) > 0)
        ? tamanhoFiltrado
        : null;

      atualizar();
    }

    ctrl.estoqueCor = ProdutosService.estoqueCor;

    ctrl.qtd = function (tamanho) {
      return ctrl.corSelecionada ? (ctrl.corSelecionada.stock[tamanho] || 0) : 0;
    };

    ctrl.selecionarCor = function (cor) {
      ctrl.corSelecionada = cor;
      if (ctrl.tamanhoSelecionado && ctrl.qtd(ctrl.tamanhoSelecionado) <= 0) {
        ctrl.tamanhoSelecionado = null;
      }
      atualizar();
    };

    ctrl.selecionarTamanho = function (tamanho) {
      ctrl.tamanhoSelecionado = tamanho;
      atualizar();
    };

    // Texto de estoque e link do WhatsApp dependem da cor/tamanho escolhidos.
    function atualizar() {
      var produto = ctrl.produto;
      var cor = ctrl.corSelecionada;
      var disponiveis = cfg.tamanhos.filter(function (t) { return ctrl.qtd(t) > 0; }).length;

      ctrl.textoEstoque = cor
        ? disponiveis + (disponiveis === 1 ? ' tamanho disponível' : ' tamanhos disponíveis') + ' na cor ' + cor.name + '.'
        : 'Selecione uma cor.';

      var mensagem = 'Olá! Tenho interesse no produto ' + produto.name +
        (cor ? ', cor ' + cor.name : '') +
        (ctrl.tamanhoSelecionado ? ', tamanho ' + ctrl.tamanhoSelecionado : '') + '.';

      ctrl.link = 'https://wa.me/' + cfg.whatsapp + '?text=' + encodeURIComponent(mensagem);
    }
  }
})();
