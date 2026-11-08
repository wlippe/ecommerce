(() => {
  'use strict';

  // <app-modal-pagina aberto pagina salvando on-fechar on-salvar="fn(pagina)">: edita o título e o texto de uma página institucional
  // (texto puro: linha em branco separa parágrafos e "## " abre um subtítulo). Emite o registro aberto com o que foi digitado e a
  // versão lida; quem abriu grava e fecha.
  const LIMITE_TITULO = 100;
  const LIMITE_CONTEUDO = 20000;

  angular
    .module('luci.modal-pagina', ['luci.core', 'luci.modal'])
    .component('appModalPagina', {
      templateUrl: '/public/components/modal-pagina/modal-pagina.html',
      bindings: {
        aberto: '<',
        pagina: '<',
        salvando: '<',
        onFechar: '&',
        onSalvar: '&'
      },
      controller: 'ModalPaginaController'
    });

  class ModalPaginaController {

    constructor() {
      this.limiteTitulo = LIMITE_TITULO;
      this.limiteConteudo = LIMITE_CONTEUDO;
      this.form = { titulo: '', conteudo: '' };
    }

    // Cada vez que a página aberta muda, o formulário recomeça com uma cópia dela.
    $onChanges(mudancas) {
      if (mudancas.pagina) {
        const pagina = this.pagina || {};
        this.form = { titulo: pagina.titulo || '', conteudo: pagina.conteudo || '' };
      }
    }

    isAlterado() {
      const pagina = this.pagina || {};
      return this.form.titulo !== (pagina.titulo || '') || this.form.conteudo !== (pagina.conteudo || '');
    }

    salvar() {
      if (this.salvando || !this.pagina || !this.isAlterado()) {
        return;
      }
      this.onSalvar({
        pagina: {
          id: this.pagina.id,
          titulo: (this.form.titulo || '').trim(),
          conteudo: (this.form.conteudo || '').trim(),
          versao: this.pagina.versao
        }
      });
    }

  }

  angular
    .module('luci.modal-pagina')
    .controller('ModalPaginaController', ModalPaginaController);
})();
