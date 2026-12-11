(() => {
  'use strict';

  // <app-footer modo="simples?" texto="..." admin-href="..." on-aviso="fn(texto, tipo)">: rodapé do site (o on-aviso leva o toast da newsletter ao container). "Acesso administrativo" aponta para o painel;
  // sem login, o servidor redireciona para /admin/login.
  angular
    .module('luci.footer', ['luci.core'])
    .component('appFooter', {
      templateUrl: '/public/components/footer/footer.html',
      bindings: {
        modo: '@?',
        texto: '@?',
        adminHref: '@?',
        onAviso: '&'
      },
      controller: 'FooterController'
    });

  class FooterController {

    // Dependências injetadas pelo Angular.
    static get $inject() {
      return ['LOJA', 'PaginaService', 'ApiService'];
    }

    // Guarda os serviços e o estado da newsletter do rodapé.
    constructor(LOJA, PaginaService, ApiService) {
      this.api = ApiService;
      this.loja = LOJA;
      this.paginaService = PaginaService;
      this.temPerguntas = false;
      this.ano = new Date().getFullYear();
      this.simples = false;
      this.emailNewsletter = '';
      this.aceiteNewsletter = false;
      this.enviandoNewsletter = false;
    }

    // E55: inscrição na newsletter. Sem aceite não chama a API; a resposta é a mesma exista ou não o e-mail.
    inscrever() {
      if (this.enviandoNewsletter) {
        return;
      }
      if (!this.aceiteNewsletter) {
        this.onAviso({ texto: 'Marque o aceite para receber e-mails de novidades e promoções.', tipo: 'aviso' });
        return;
      }
      this.enviandoNewsletter = true;
      this.paginaService.inscreverNewsletter(this.emailNewsletter)
        .then(() => {
          this.emailNewsletter = '';
          this.aceiteNewsletter = false;
          this.onAviso({ texto: 'Se o e-mail for válido, enviaremos um link para confirmar a inscrição.', tipo: 'sucesso' });
        })
        .catch((resposta) => this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' }))
        .finally(() => {
          this.enviandoNewsletter = false;
        });
    }

    // Só as páginas ativas aparecem (a meta "loja" traz os slugs visíveis; o liga/desliga geral esvazia a lista).
    mostra(slug) {
      return this.loja.paginas.indexOf(slug) > -1;
    }

    // Perguntas frequentes (E43): o link só aparece com pergunta ativa (a API já devolve vazio com as páginas da loja desligadas).
    $onInit() {
      if (this.modo === 'simples' || !this.loja.temFuncionalidade('perguntas')) {
        return;
      }
      this.paginaService.listarPerguntas()
        .then((perguntas) => {
          this.temPerguntas = perguntas.length > 0;
        })
        .catch(angular.noop);
    }

    // Liga o modo simples do rodapé quando pedido.
    $onChanges(mudancas) {
      if (mudancas.modo) {
        this.simples = this.modo === 'simples';
      }
    }

  }

  angular
    .module('luci.footer')
    .controller('FooterController', FooterController);
})();
