// <app-galeria-upload imagens="[...]" on-change="fn(imagens)">: seleção de várias imagens (clique ou arrastar),
// miniaturas, remover e escolher a capa (a primeira da lista).
// Cada imagem é { id, file, url }. O componente não guarda a lista: devolve uma lista nova ao pai.
(function () {
  'use strict';

  angular
    .module('luci.galeria-upload', [])
    .component('appGaleriaUpload', {
      templateUrl: '/public/components/galeria-upload/galeria-upload.html',
      bindings: {
        imagens: '<',
        onChange: '&'    // onChange({imagens})
      },
      controller: GaleriaUploadController
    });

  GaleriaUploadController.$inject = ['$element', '$scope'];
  function GaleriaUploadController($element, $scope) {
    var ctrl = this;
    var input = null;
    var zona = null;

    ctrl.arrastando = false;

    ctrl.$postLink = function () {
      input = $element[0].querySelector('input[type="file"]');
      zona = $element[0].querySelector('.image-dropzone');

      input.addEventListener('change', aoSelecionar);
      zona.addEventListener('dragover', aoArrastar);
      zona.addEventListener('dragleave', aoSair);
      zona.addEventListener('drop', aoSoltar);
    };

    ctrl.$onDestroy = function () {
      if (!input) { return; }
      input.removeEventListener('change', aoSelecionar);
      zona.removeEventListener('dragover', aoArrastar);
      zona.removeEventListener('dragleave', aoSair);
      zona.removeEventListener('drop', aoSoltar);
    };

    // Eventos nativos acontecem fora do AngularJS: $applyAsync avisa o ciclo de atualização.
    function aoSelecionar(evento) {
      var arquivos = Array.prototype.slice.call(evento.target.files || []);
      input.value = '';   // permite escolher o mesmo arquivo de novo
      $scope.$applyAsync(function () { adicionar(arquivos); });
    }

    function aoArrastar(evento) {
      evento.preventDefault();
      $scope.$applyAsync(function () { ctrl.arrastando = true; });
    }

    function aoSair() {
      $scope.$applyAsync(function () { ctrl.arrastando = false; });
    }

    function aoSoltar(evento) {
      evento.preventDefault();
      var arquivos = Array.prototype.slice.call(evento.dataTransfer.files || []);
      $scope.$applyAsync(function () {
        ctrl.arrastando = false;
        adicionar(arquivos);
      });
    }

    function adicionar(arquivos) {
      var novas = arquivos
        .filter(function (arquivo) { return arquivo.type.indexOf('image/') === 0; })
        .map(function (arquivo) {
          return {
            id: Date.now() + '-' + Math.random().toString(36).slice(2),
            file: arquivo,
            url: URL.createObjectURL(arquivo)
          };
        });
      if (novas.length) {
        ctrl.onChange({ imagens: (ctrl.imagens || []).concat(novas) });
      }
    }

    ctrl.abrirSeletor = function () {
      input.click();
    };

    ctrl.teclar = function (evento) {
      if (evento.key === 'Enter' || evento.key === ' ') {
        evento.preventDefault();
        ctrl.abrirSeletor();
      }
    };

    ctrl.remover = function (imagem) {
      URL.revokeObjectURL(imagem.url);
      ctrl.onChange({ imagens: ctrl.imagens.filter(function (item) { return item.id !== imagem.id; }) });
    };

    ctrl.definirCapa = function (imagem) {
      ctrl.onChange({ imagens: [imagem].concat(ctrl.imagens.filter(function (item) { return item.id !== imagem.id; })) });
    };
  }
})();
