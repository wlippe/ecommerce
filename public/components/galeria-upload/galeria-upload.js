(() => {
  'use strict';

  // <app-galeria-upload imagens="[...]" on-change="fn(imagens)" on-aviso="fn(tipo, texto)">: galeria do produto; a primeira é a capa.
  // Item: { id, url, nome, file (imagem nova) ou arquivo (imagem já salva) }. Fora do padrão do servidor (JPG/PNG/WEBP,
  // até 5 MB, até 10 imagens) é recusado com aviso.
  const TIPOS_ACEITOS = ['image/jpeg', 'image/png', 'image/webp'];
  const TAMANHO_MAXIMO = 5 * 1024 * 1024;
  const LIMITE_IMAGENS = 10;

  angular
    .module('luci.galeria-upload', [])
    .component('appGaleriaUpload', {
      templateUrl: '/public/components/galeria-upload/galeria-upload.html',
      bindings: {
        imagens: '<',
        onChange: '&',
        onAviso: '&'
      },
      controller: 'GaleriaUploadController'
    });

  class GaleriaUploadController {

    // Dependências injetadas pelo Angular.
    static get $inject() {
      return ['$element', '$scope'];
    }

    // Guarda os elementos e prende os tratadores de eventos ao controller.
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

    // Localiza o campo de arquivo e a zona de soltar e registra os eventos.
    $postLink() {
      this.input = this.$element[0].querySelector('input[type="file"]');
      this.zona = this.$element[0].querySelector('.image-dropzone');

      this.input.addEventListener('change', this.aoSelecionar);
      this.zona.addEventListener('dragover', this.aoArrastar);
      this.zona.addEventListener('dragleave', this.aoSair);
      this.zona.addEventListener('drop', this.aoSoltar);
    }

    // Remove os eventos registrados no $postLink.
    $onDestroy() {
      if (!this.input) {
        return;
      }
      this.input.removeEventListener('change', this.aoSelecionar);
      this.zona.removeEventListener('dragover', this.aoArrastar);
      this.zona.removeEventListener('dragleave', this.aoSair);
      this.zona.removeEventListener('drop', this.aoSoltar);
    }

    // Recebe os arquivos escolhidos no seletor.
    aoSelecionar(evento) {
      const arquivos = Array.from(evento.target.files || []);
      this.input.value = '';
      this.$scope.$applyAsync(() => this.adicionar(arquivos));
    }

    // Marca a zona como alvo enquanto arrasta arquivos sobre ela.
    aoArrastar(evento) {
      evento.preventDefault();
      this.$scope.$applyAsync(() => {
        this.arrastando = true;
      });
    }

    // Tira a marca de alvo quando o arraste sai da zona.
    aoSair() {
      this.$scope.$applyAsync(() => {
        this.arrastando = false;
      });
    }

    // Recebe os arquivos soltos na zona.
    aoSoltar(evento) {
      evento.preventDefault();
      const arquivos = Array.from(evento.dataTransfer.files || []);
      this.$scope.$applyAsync(() => {
        this.arrastando = false;
        this.adicionar(arquivos);
      });
    }

    // Aceita só JPG, PNG ou WEBP de até 5 MB e o limite de imagens, avisando o que foi recusado.
    adicionar(arquivos) {
      const validos = arquivos.filter((arquivo) => TIPOS_ACEITOS.indexOf(arquivo.type) > -1 && arquivo.size <= TAMANHO_MAXIMO);
      const vagas = Math.max(0, LIMITE_IMAGENS - (this.imagens || []).length);
      if (validos.length < arquivos.length) {
        const recusados = arquivos.length - validos.length;
        const rotulo = recusados === 1 ? '1 arquivo recusado' : recusados + ' arquivos recusados';
        this.onAviso({ tipo: 'erro', texto: rotulo + ': use imagens JPG, PNG ou WEBP de até 5 MB.' });
      }
      if (validos.length > vagas) {
        this.onAviso({ tipo: 'erro', texto: 'Cada produto pode ter até ' + LIMITE_IMAGENS + ' imagens.' });
      }

      const novas = validos.slice(0, vagas)
        .map((arquivo) => ({
          id: Date.now() + '-' + Math.random().toString(36).slice(2),
          file: arquivo,
          nome: arquivo.name,
          url: URL.createObjectURL(arquivo)
        }));
      if (novas.length) {
        this.onChange({ imagens: [...(this.imagens || []), ...novas] });
      }
    }

    // Abre o seletor de arquivos do navegador.
    abrirSeletor() {
      this.input.click();
    }

    // Enter ou espaço na zona abre o seletor.
    teclar(evento) {
      if (evento.key === 'Enter' || evento.key === ' ') {
        evento.preventDefault();
        this.abrirSeletor();
      }
    }

    // Tira a imagem da galeria (libera a prévia se era nova).
    remover(imagem) {
      if (imagem.file) {
        URL.revokeObjectURL(imagem.url);
      }
      this.onChange({ imagens: this.imagens.filter((item) => item.id !== imagem.id) });
    }

    // Move a imagem para a primeira posição, que é a capa.
    definirCapa(imagem) {
      this.onChange({ imagens: [imagem, ...this.imagens.filter((item) => item.id !== imagem.id)] });
    }

  }

  angular
    .module('luci.galeria-upload')
    .controller('GaleriaUploadController', GaleriaUploadController);
})();
