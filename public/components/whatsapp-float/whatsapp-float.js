// <app-whatsapp-float mensagem="...">: botão flutuante do WhatsApp.
// O número vem de CATALOGO_CONFIG.whatsapp (ou do atributo numero="...").
(function () {
  'use strict';

  angular
    .module('luci.whatsapp-float', ['luci.core'])
    .component('appWhatsappFloat', {
      templateUrl: '/public/components/whatsapp-float/whatsapp-float.html',
      bindings: {
        numero: '@?',
        mensagem: '@?'
      },
      controller: WhatsappFloatController
    });

  WhatsappFloatController.$inject = ['CATALOGO_CONFIG'];
  function WhatsappFloatController(cfg) {
    var ctrl = this;

    ctrl.$onChanges = function () {
      var texto = ctrl.mensagem ? '?text=' + encodeURIComponent(ctrl.mensagem) : '';
      ctrl.href = 'https://wa.me/' + (ctrl.numero || cfg.whatsapp) + texto;
    };
  }
})();
