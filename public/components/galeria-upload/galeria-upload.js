(() => {
  'use strict';

  angular
    .module('luci.galeria-upload', [])
    .component('appGaleriaUpload', {
      templateUrl: '/public/components/galeria-upload/galeria-upload.html',
      bindings: {
        imagens: '<',
        onChange: '&'
      },
      controller: 'GaleriaUploadController'
    });

  class GaleriaUploadController {

    static get $inject() {
      return ['$element', '$scope'];
    }

    constructor($element, $scope) {
      this.$element = $element;
      this.$scope = $scope;
      this.input = null;
      this.zona = null;
      this.arrastando = false;

      this.aoSelecionar = this.aoSelecionar.bind(this);
      this.aoArrastar = this.aoArrastar.bind(this);
      this.aoSair = this.aoSair.bind(this);
      this.aoSoltar = this.aoSoltar.bind(this);
    }

    $postLink() {
      this.input = this.$element[0].querySelector('input[type="file"]');
      this.zona = this.$element[0].querySelector('.image-dropzone');

      this.input.addEventListener('change', this.aoSelecionar);
      this.zona.addEventListener('dragover', this.aoArrastar);
      this.zona.addEventListener('dragleave', this.aoSair);
      this.zona.addEventListener('drop', this.aoSoltar);
    }

    $onDestroy() {
      if (!this.input) {
        return;
      }
      this.input.removeEventListener('change', this.aoSelecionar);
      this.zona.removeEventListener('dragover', this.aoArrastar);
      this.zona.removeEventListener('dragleave', this.aoSair);
      this.zona.removeEventListener('drop', this.aoSoltar);
    }

    aoSelecionar(evento) {
      const arquivos = Array.from(evento.target.files || []);
      this.input.value = '';
      this.$scope.$applyAsync(() => this.adicionar(arquivos));
    }

    aoArrastar(evento) {
      evento.preventDefault();
      this.$scope.$applyAsync(() => {
        this.arrastando = true;
      });
    }

    aoSair() {
      this.$scope.$applyAsync(() => {
        this.arrastando = false;
      });
    }

    aoSoltar(evento) {
      evento.preventDefault();
      const arquivos = Array.from(evento.dataTransfer.files || []);
      this.$scope.$applyAsync(() => {
        this.arrastando = false;
        this.adicionar(arquivos);
      });
    }

    adicionar(arquivos) {
      const novas = arquivos
        .filter((arquivo) => arquivo.type.indexOf('image/') === 0)
        .map((arquivo) => ({
          id: Date.now() + '-' + Math.random().toString(36).slice(2),
          file: arquivo,
          url: URL.createObjectURL(arquivo)
        }));
      if (novas.length) {
        this.onChange({ imagens: [...(this.imagens || []), ...novas] });
      }
    }

    abrirSeletor() {
      this.input.click();
    }

    teclar(evento) {
      if (evento.key === 'Enter' || evento.key === ' ') {
        evento.preventDefault();
        this.abrirSeletor();
      }
    }

    remover(imagem) {
      URL.revokeObjectURL(imagem.url);
      this.onChange({ imagens: this.imagens.filter((item) => item.id !== imagem.id) });
    }

    definirCapa(imagem) {
      this.onChange({ imagens: [imagem, ...this.imagens.filter((item) => item.id !== imagem.id)] });
    }

  }

  angular
    .module('luci.galeria-upload')
    .controller('GaleriaUploadController', GaleriaUploadController);
})();
