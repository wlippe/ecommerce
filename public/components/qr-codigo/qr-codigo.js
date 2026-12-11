(() => {
  'use strict';

  // <app-qr-codigo texto="..." rotulo="...">: desenha o QR Code do texto num <canvas>, no próprio navegador, com a biblioteca
  // public/lib/qrcode.min.js (qrcode-generator); o texto (ex.: o segredo das duas etapas) não vai a nenhum serviço externo.
  const MARGEM = 4;
  const ESCALA = 4;

  angular
    .module('luci.qr-codigo', [])
    .component('appQrCodigo', {
      templateUrl: '/public/components/qr-codigo/qr-codigo.html',
      bindings: {
        texto: '<',
        rotulo: '@?'
      },
      controller: 'QrCodigoController'
    });

  class QrCodigoController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$element', '$window'];
    }

    // Guarda o elemento e a janela, de onde vem a biblioteca qrcode.
    constructor($element, $window) {
      this.$element = $element;
      this.$window = $window;
    }

    // Desenha o QR Code quando o canvas já existe.
    $postLink() {
      this.desenhar();
    }

    // Redesenha o QR Code quando o texto muda.
    $onChanges() {
      this.desenhar();
    }

    // Desenha o texto como QR Code no canvas (preto no branco); sem texto ou sem a biblioteca, só limpa.
    desenhar() {
      const canvas = this.$element[0].querySelector('canvas');
      if (!canvas) {
        return;
      }
      const contexto = canvas.getContext('2d');
      contexto.clearRect(0, 0, canvas.width, canvas.height);
      if (!this.texto || typeof this.$window.qrcode !== 'function') {
        return;
      }
      const qr = this.$window.qrcode(0, 'M');
      qr.addData(this.texto);
      qr.make();
      const modulos = qr.getModuleCount();
      canvas.width = (modulos + MARGEM * 2) * ESCALA;
      canvas.height = canvas.width;
      // Preto no branco sempre, independente do tema: é o contraste que a câmera do celular lê.
      contexto.fillStyle = '#ffffff';
      contexto.fillRect(0, 0, canvas.width, canvas.height);
      contexto.fillStyle = '#000000';
      for (let linha = 0; linha < modulos; linha++) {
        for (let coluna = 0; coluna < modulos; coluna++) {
          if (qr.isDark(linha, coluna)) {
            contexto.fillRect((coluna + MARGEM) * ESCALA, (linha + MARGEM) * ESCALA, ESCALA, ESCALA);
          }
        }
      }
    }

  }

  angular
    .module('luci.qr-codigo')
    .controller('QrCodigoController', QrCodigoController);
})();
