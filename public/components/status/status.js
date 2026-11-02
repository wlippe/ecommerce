(() => {
  'use strict';

  angular
    .module('luci.status', [])
    .component('appStatus', {
      templateUrl: '/public/components/status/status.html',
      transclude: true,
      bindings: {
        tipo: '@'
      }
    });
})();
