(() => {
  'use strict';

  // <app-navbar termo on-buscar="fn(termo)" modo="admin?" voltar-href voltar-texto rotulo>: topo do site com a marca da loja
  // e a busca do catálogo; no modo admin, o link de volta e o rótulo da área.
  angular
    .module('luci.navbar', ['luci.core'])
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

    static get $inject() {
      return ['LOJA'];
    }

    constructor(LOJA) {
      this.loja = LOJA;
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
