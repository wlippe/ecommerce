// <app-login-intro>: painel de apresentação à esquerda do login (conteúdo estático).
(function () {
  'use strict';

  angular
    .module('luci.login-intro', [])
    .component('appLoginIntro', {
      templateUrl: '/public/components/login-intro/login-intro.html'
    });
})();
