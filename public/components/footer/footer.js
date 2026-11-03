(() => {
  'use strict';

  // <app-footer modo="simples?" texto="..." admin-href="...">: rodapé do site. "Acesso administrativo" aponta para o painel;
  // sem login, o servidor redireciona para /admin/login.
  angular
    .module('luci.footer', ['luci.core'])
    .component('appFooter', {
      templateUrl: '/public/components/footer/footer.html',
      bindings: {
        modo: '@?',
        texto: '@?',
        adminHref: '@?'
      },
      controller: 'FooterController'
    });

  class FooterController {

    static get $inject() {
      return ['LOJA'];
    }

    constructor(LOJA) {
      this.loja = LOJA;
      this.ano = new Date().getFullYear();
      this.simples = false;
    }

    $onChanges(mudancas) {
      if (mudancas.modo) {
        this.simples = this.modo === 'simples';
      }
    }

  }

  angular
    .module('luci.footer')
    .controller('FooterController', FooterController);
})();
