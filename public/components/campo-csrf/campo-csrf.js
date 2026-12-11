(() => {
  'use strict';

  // <app-campo-csrf> dentro de um <form method="post"> nativo: envia o token CSRF da sessão no campo token_csrf.
  angular
    .module('luci.campo-csrf', ['luci.core'])
    .component('appCampoCsrf', {
      templateUrl: '/public/components/campo-csrf/campo-csrf.html',
      controller: 'CampoCsrfController'
    });

  class CampoCsrfController {

    // Serviços injetados no controller.
    static get $inject() {
      return ['CsrfService'];
    }

    // Guarda o nome do campo e começa sem token.
    constructor(CsrfService) {
      this.csrfService = CsrfService;
      this.campo = CsrfService.getCampo();
      this.token = '';
    }

    // Busca o token CSRF da sessão para o campo oculto.
    $onInit() {
      this.csrfService.obter()
        .then((token) => {
          this.token = token;
        })
        .catch(angular.noop);
    }

  }

  angular
    .module('luci.campo-csrf')
    .controller('CampoCsrfController', CampoCsrfController);
})();
