(() => {
  'use strict';

  angular
    .module('luci.whatsapp-float', ['luci.core'])
    .component('appWhatsappFloat', {
      templateUrl: '/public/components/whatsapp-float/whatsapp-float.html',
      bindings: {
        numero: '@?',
        mensagem: '@?',
        onAviso: '&'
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

    // Sem número configurado o link não abre e o visitante é avisado.
    abrir(evento) {
      if (!this.numero && !this.config.whatsapp) {
        evento.preventDefault();
        this.onAviso({ tipo: 'erro', texto: 'WhatsApp indisponível no momento. Tente novamente mais tarde.' });
      }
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
