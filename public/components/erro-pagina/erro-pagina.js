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

    static get $inject() {
      return ['LOJA'];
    }

    constructor(LOJA) {
      this.loja = LOJA;
    }

    $onInit() {
      this.linkHref = this.linkHref || '/';
    }

  }

  angular
    .module('luci.erro-pagina')
    .controller('ErroPaginaController', ErroPaginaController);
})();
