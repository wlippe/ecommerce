// <app-produto-card produto="p" filtros="..." on-abrir="fn(produto)">: card de um produto na vitrine.
(function () {
  'use strict';

  angular
    .module('luci.produto-card', ['luci.core'])
    .component('appProdutoCard', {
      templateUrl: '/public/components/produto-card/produto-card.html',
      bindings: {
        produto: '<',
        filtros: '<',    // usado para destacar as cores que combinam com o filtro
        onAbrir: '&'     // onAbrir({produto})
      },
      controller: ProdutoCardController
    });

  ProdutoCardController.$inject = ['ProdutosService', 'CATALOGO_CONFIG'];
  
  function ProdutoCardController(ProdutosService, cfg) {
    var ctrl = this;

    ctrl.$onChanges = function (mudancas) {
      if (mudancas.produto || mudancas.filtros) {
        montar();
      }
    };

    // Calcula uma vez por mudança (e não a cada digest) o que o template mostra.
    function montar() {
      var produto = ctrl.produto;
      if (!produto) { return; }

      var filtrandoPorCor = !!(ctrl.filtros && ctrl.filtros.cores.length);
      var casam = ProdutosService.coresCorrespondentes(produto, ctrl.filtros).map(function (c) { return c.name; });

      ctrl.promo = ProdutosService.ehPromocao(produto);

      ctrl.pontos = produto.colors.slice(0, 5).map(function (cor) {
        return { nome: cor.name, hex: cor.hex, match: filtrandoPorCor && casam.indexOf(cor.name) > -1 };
      });

      ctrl.rotuloCores = produto.colors.length + (produto.colors.length === 1 ? ' cor' : ' cores');

      ctrl.tamanhos = cfg.tamanhos.map(function (nome) {
        return { nome: nome, disponivel: ProdutosService.temTamanho(produto, nome) };
      });
    }

    ctrl.abrir = function () {
      ctrl.onAbrir({ produto: ctrl.produto });
    };

    ctrl.teclar = function (evento) {
      if (evento.key === 'Enter' || evento.key === ' ') {
        evento.preventDefault();
        ctrl.abrir();
      }
    };
  }
})();
