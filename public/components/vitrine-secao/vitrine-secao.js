(() => {
  'use strict';

  // <app-vitrine-secao secao="{titulo, produtos}" tamanhos exibir>: uma seção da home da loja (título e cards dos produtos, com rolagem
  // horizontal no celular). Usa o <app-produto-card> do catálogo; o card é o mesmo, sem filtro aplicado. on-aviso leva o resultado do coração (E51) ao toast do catálogo.
  angular
    .module('luci.vitrine-secao', ['luci.core', 'luci.produto-card'])
    .component('appVitrineSecao', {
      templateUrl: '/public/components/vitrine-secao/vitrine-secao.html',
      bindings: {
        secao: '<',
        tamanhos: '<',
        exibir: '<',
        onAviso: '&'
      },
      controller: 'VitrineSecaoController'
    });

  class VitrineSecaoController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['CatalogoService'];
    }

    // Inicia os filtros vazios usados pelos cards da seção.
    constructor(CatalogoService) {
      this.filtros = CatalogoService.filtrosVazios();
    }

  }

  angular
    .module('luci.vitrine-secao')
    .controller('VitrineSecaoController', VitrineSecaoController);
})();
