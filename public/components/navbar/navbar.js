(() => {
  'use strict';

  // <app-navbar termo on-buscar="fn(termo)" carrinho="unidades" sem-busca="true?" modo="admin?" voltar-href voltar-texto rotulo>:
  // topo do site com a marca da loja, a busca do catálogo e o ícone do carrinho; no modo admin, o link de volta e o rótulo da área.
  angular
    .module('luci.navbar', ['luci.core'])
    .component('appNavbar', {
      templateUrl: '/public/components/navbar/navbar.html',
      bindings: {
        termo: '<',
        onBuscar: '&',
        carrinho: '<?',
        semBusca: '@?',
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

    mostrarBusca() {
      return !this.admin && this.loja.filtros.busca && this.semBusca !== 'true';
    }

    alterou() {
      this.onBuscar({ termo: this.valor });
    }

  }

  angular
    .module('luci.navbar')
    .controller('NavbarController', NavbarController);
})();
