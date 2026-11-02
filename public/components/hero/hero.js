// <app-hero>: faixa de apresentação do catálogo (conteúdo estático).
(function () {
  'use strict';

  angular
    .module('luci.hero', [])
    .component('appHero', {
      templateUrl: '/public/components/hero/hero.html'
    });
})();
