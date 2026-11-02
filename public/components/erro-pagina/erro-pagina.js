// <app-erro-pagina codigo="404" titulo="..." mensagem="..." link-texto="..." link-href="/">
// Página de erro centralizada. Serve para 404, 403, 500 etc. trocando só os textos.
(function () {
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
      controller: function () {
        this.$onInit = function () { this.linkHref = this.linkHref || './'; };
      }
    });
})();
