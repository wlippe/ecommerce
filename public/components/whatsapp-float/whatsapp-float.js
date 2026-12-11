(() => {
  'use strict';

  // <app-whatsapp-float on-aviso="fn(texto, tipo)">: botão flutuante do catálogo; número e frase vêm da loja (LOJA).
  angular
    .module('luci.whatsapp-float', ['luci.core'])
    .component('appWhatsappFloat', {
      templateUrl: '/public/components/whatsapp-float/whatsapp-float.html',
      bindings: {
        onAviso: '&'
      },
      controller: 'WhatsappFloatController'
    });

  class WhatsappFloatController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['LOJA'];
    }

    // Guarda os dados da loja (número e frase do WhatsApp).
    constructor(LOJA) {
      this.loja = LOJA;
    }

    // Sem número configurado o link não abre e o visitante é avisado.
    abrir(evento) {
      if (!this.loja.whatsapp) {
        evento.preventDefault();
        this.onAviso({ tipo: 'erro', texto: 'WhatsApp indisponível no momento. Tente novamente mais tarde.' });
      }
    }

    // Monta o link do WhatsApp com o número e a frase da loja.
    $onInit() {
      this.href = 'https://wa.me/' + this.loja.whatsapp + '?text=' + encodeURIComponent(this.loja.mensagemFlutuante);
    }

  }

  angular
    .module('luci.whatsapp-float')
    .controller('WhatsappFloatController', WhatsappFloatController);
})();
