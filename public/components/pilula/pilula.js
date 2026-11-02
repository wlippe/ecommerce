// <app-pilula texto="" cor="#hex" removivel="true" rotulo-remover="" on-remover="fn()">: etiqueta de tamanho ou cor.
(function () {
  'use strict';

  angular
    .module('luci.pilula', [])
    .component('appPilula', {
      templateUrl: '/public/components/pilula/pilula.html',
      bindings: {
        texto: '@',
        cor: '@?',             // com cor, mostra a bolinha
        removivel: '@?',       // 'true' mostra o botão de remover
        rotuloRemover: '@?',   // aria-label do botão
        onRemover: '&'
      }
    });
})();
