(() => {
  'use strict';

  angular
    .module('luci.erro-pagina', ['luci.core'])
    .component('appErroPagina', {
      templateUrl: '/public/components/erro-pagina/erro-pagina.html',
      bindings: {
        codigo: '@',
        titulo: '@',
        mensagem: '@',
        linkTexto: '@',
        linkHref: '@?'
      },
      controller: 'ErroPaginaController'
    });

  class ErroPaginaController {

    // Serviços injetados no controller.
    static get $inject() {
      return ['LOJA'];
    }

    // Guarda os dados da loja.
    constructor(LOJA) {
      this.loja = LOJA;
    }

    // Usa a página inicial quando não há link de destino.
    $onInit() {
      this.linkHref = this.linkHref || '/';
    }

  }

  angular
    .module('luci.erro-pagina')
    .controller('ErroPaginaController', ErroPaginaController);
})();
