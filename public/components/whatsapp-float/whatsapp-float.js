(() => {
  'use strict';

  angular
    .module('luci.whatsapp-float', ['luci.core'])
    .component('appWhatsappFloat', {
      templateUrl: '/public/components/whatsapp-float/whatsapp-float.html',
      bindings: {
        numero: '@?',
        mensagem: '@?'
      },
      controller: 'WhatsappFloatController'
    });

  class WhatsappFloatController {

    static get $inject() {
      return ['CATALOGO_CONFIG'];
    }

    constructor(config) {
      this.config = config;
    }

    $onChanges() {
      const texto = this.mensagem ? '?text=' + encodeURIComponent(this.mensagem) : '';
      this.href = 'https://wa.me/' + (this.numero || this.config.whatsapp) + texto;
    }

  }

  angular
    .module('luci.whatsapp-float')
    .controller('WhatsappFloatController', WhatsappFloatController);
})();
