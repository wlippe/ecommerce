(() => {
  'use strict';

  angular
    .module('luci.footer', [])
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

    constructor() {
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
