(() => {
  'use strict';

  // <app-modal-avaliacao aberto="..." item="item do pedido" on-fechar on-salvar="fn(dados, fotos, aviso)">: o cliente avalia (ou corrige) um item
  // entregue (E54): nota de 1 a 5 em estrelas (botões acessíveis), comentário em texto puro com contador e até 3 fotos com prévia. Na
  // correção (item.avaliacao) as fotos atuais podem ser retiradas e novas entram até o total de 3. on-salvar devolve a promessa do envio
  // (quem abriu fecha o modal no sucesso; no erro ele continua aberto e o container avisa pelo toast); com aviso (dados nulo) só pede o
  // toast de orientação.
  const TAMANHO_MAXIMO_FOTO = 5242880;
  const TIPOS_FOTO = ['image/jpeg', 'image/png', 'image/webp'];

  angular
    .module('luci.modal-avaliacao', ['luci.core', 'luci.modal'])
    .component('appModalAvaliacao', {
      templateUrl: '/public/components/modal-avaliacao/modal-avaliacao.html',
      bindings: {
        aberto: '<',
        item: '<',
        onFechar: '&',
        onSalvar: '&'
      },
      controller: 'ModalAvaliacaoController'
    });

  class ModalAvaliacaoController {

    // Dependências injetadas pelo Angular.
    static get $inject() {
      return ['$q', '$element', '$scope', '$window', 'AvaliacaoService'];
    }

    // Guarda os serviços e inicia o formulário da avaliação.
    constructor($q, $element, $scope, $window, AvaliacaoService) {
      this.$q = $q;
      this.$element = $element;
      this.$scope = $scope;
      this.$window = $window;
      this.avaliacaoService = AvaliacaoService;
      this.notas = AvaliacaoService.notas;
      this.limiteComentario = AvaliacaoService.limiteComentario;
      this.maximoFotos = AvaliacaoService.maximoFotos;
      this.nota = 0;
      this.comentario = '';
      this.atuais = [];
      this.novas = [];
      this.processando = false;
    }

    // Liga o campo de fotos ao tratamento de arquivos.
    $postLink() {
      const campo = this.$element[0].querySelector('#avaliacaoFotos');
      if (campo) {
        campo.addEventListener('change', () => this.$scope.$applyAsync(() => this.lerFotos(campo)));
      }
    }

    // Libera as prévias das fotos novas.
    $onDestroy() {
      this.liberarPrevias();
    }

    // Cada abertura recomeça com a avaliação atual do item (correção) ou em branco.
    $onChanges(mudancas) {
      if (mudancas.aberto && this.aberto) {
        const avaliacao = (this.item && this.item.avaliacao) || null;
        this.nota = avaliacao ? avaliacao.nota : 0;
        this.comentario = avaliacao ? (avaliacao.comentario || '') : '';
        this.atuais = avaliacao ? avaliacao.fotos.slice() : [];
        this.liberarPrevias();
        this.novas = [];
        const campo = this.$element[0].querySelector('#avaliacaoFotos');
        if (campo) {
          campo.value = '';
        }
      }
    }

    // Diz se o item já tem avaliação (edição).
    isCorrecao() {
      return !!(this.item && this.item.avaliacao);
    }

    // Define a nota em estrelas, se não estiver enviando.
    escolher(nota) {
      if (!this.processando) {
        this.nota = nota;
      }
    }

    // Quantas fotos ainda cabem (as atuais que continuam contam).
    vagas() {
      return this.maximoFotos - this.atuais.length;
    }

    // Tira uma foto já enviada da lista que será mantida.
    retirarAtual(foto) {
      this.atuais = this.atuais.filter((f) => f.id !== foto.id);
    }

    // Descarta uma foto nova e libera a prévia.
    retirarNova(indice) {
      const nova = this.novas[indice];
      if (nova) {
        this.$window.URL.revokeObjectURL(nova.previa);
      }
      this.novas = this.novas.filter((n, i) => i !== indice);
    }

    // Libera as URLs de prévia das fotos novas.
    liberarPrevias() {
      this.novas.forEach((nova) => this.$window.URL.revokeObjectURL(nova.previa));
    }

    // Escolher fotos substitui as novas anteriores; confere tipo, tamanho e a quantidade que ainda cabe (o servidor confere de novo).
    lerFotos(campo) {
      const escolhidas = Array.from(campo.files || []);
      campo.value = '';
      if (escolhidas.length > this.vagas() || escolhidas.some((f) => f.size > TAMANHO_MAXIMO_FOTO || TIPOS_FOTO.indexOf(f.type) < 0)) {
        this.avisar('Envie até ' + this.maximoFotos + ' fotos JPG, PNG ou WEBP de até 5 MB no total.');
        return;
      }
      this.liberarPrevias();
      this.novas = escolhidas.map((arquivo) => ({ arquivo: arquivo, previa: this.$window.URL.createObjectURL(arquivo) }));
    }

    // Pede ao container um toast de aviso, sem enviar nada.
    avisar(texto) {
      this.onSalvar({ dados: null, fotos: null, aviso: texto });
    }

    // Valida a nota e envia a avaliação (e as fotos) ao container.
    salvar() {
      if (this.processando) {
        return;
      }
      if (!this.nota) {
        this.avisar('Escolha uma nota de 1 a 5 estrelas.');
        return;
      }
      const dados = { id_item: this.item.id, nota: this.nota, comentario: String(this.comentario || '').trim() };
      if (this.isCorrecao()) {
        dados.id = this.item.avaliacao.id;
        dados.manter = this.atuais.map((f) => f.id);
      }
      this.processando = true;
      this.$q.when(this.onSalvar({ dados: dados, fotos: this.novas.map((n) => n.arquivo) }))
        .catch(angular.noop)
        .finally(() => {
          this.processando = false;
        });
    }

  }

  angular
    .module('luci.modal-avaliacao')
    .controller('ModalAvaliacaoController', ModalAvaliacaoController);
})();
