(() => {
  'use strict';

  angular
    .module('luci.erro-pagina', [])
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

    $onInit() {
      this.linkHref = this.linkHref || './';
    }

  }

  angular
    .module('luci.erro-pagina')
    .controller('ErroPaginaController', ErroPaginaController);
})();
