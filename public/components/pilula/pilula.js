(() => {
  'use strict';

  angular
    .module('luci.pilula', [])
    .component('appPilula', {
      templateUrl: '/public/components/pilula/pilula.html',
      bindings: {
        texto: '@',
        cor: '@?',
        removivel: '@?',
        rotuloRemover: '@?',
        onRemover: '&'
      }
    });
})();
