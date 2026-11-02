(() => {
  'use strict';

  angular
    .module('luci.navbar', [])
    .component('appNavbar', {
      templateUrl: '/public/components/navbar/navbar.html',
      bindings: {
        termo: '<',
        onBuscar: '&',
        modo: '@?',
        voltarHref: '@?',
        voltarTexto: '@?',
        rotulo: '@?'
      },
      controller: 'NavbarController'
    });

  class NavbarController {

    constructor() {
      this.valor = '';
      this.admin = false;
    }

    $onChanges(mudancas) {
      if (mudancas.termo) {
        this.valor = this.termo || '';
      }
      if (mudancas.modo) {
        this.admin = this.modo === 'admin';
      }
    }

    alterou() {
      this.onBuscar({ termo: this.valor });
    }

  }

  angular
    .module('luci.navbar')
    .controller('NavbarController', NavbarController);
})();
