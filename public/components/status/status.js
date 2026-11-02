// <app-status tipo="ok|low|out|lilac">Texto</app-status>: selo colorido de situação.
(function () {
  'use strict';

  angular
    .module('luci.status', [])
    .component('appStatus', {
      templateUrl: '/public/components/status/status.html',
      transclude: true,
      bindings: {
        tipo: '@'   // ok (verde) | low (laranja) | out (rosa) | lilac
      }
    });
})();
