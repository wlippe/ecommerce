(() => {
  'use strict';

  // <app-hero banner="{etiqueta, titulo, texto, corInicial, corFinal, tamanho...}">: banner da vitrine, configurado no painel.
  angular
    .module('luci.hero', ['luci.core'])
    .component('appHero', {
      templateUrl: '/public/components/hero/hero.html',
      bindings: {
        banner: '<'
      },
      controller: 'HeroController'
    });

  class HeroController {

    static get $inject() {
      return ['BannerService'];
    }

    constructor(BannerService) {
      this.bannerService = BannerService;
      this.estilos = BannerService.estilos(null);
    }

    $onChanges() {
      this.estilos = this.bannerService.estilos(this.banner);
    }

  }

  angular
    .module('luci.hero')
    .controller('HeroController', HeroController);
})();
