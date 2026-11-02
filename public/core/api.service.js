(() => {
  'use strict';

  const MENSAGEM_ERRO = 'Não foi possível concluir a operação. Tente novamente.';

  // Cliente da API PHP: respostas vêm como {data}; o token CSRF é anexado pelo CsrfInterceptor.
  class ApiService {

    static get $inject() {
      return ['$http', '$q', '$window'];
    }

    constructor($http, $q, $window) {
      this.$http = $http;
      this.$q = $q;
      this.$window = $window;
    }

    get(url) {
      return this.responder(this.$http.get(url));
    }

    post(url, dados) {
      return this.responder(this.$http.post(url, dados));
    }

    // FormData vai como está: o navegador monta o multipart com o boundary.
    postArquivos(url, formulario) {
      return this.responder(this.$http.post(url, formulario, {
        headers: { 'Content-Type': undefined },
        transformRequest: angular.identity
      }));
    }

    responder(requisicao) {
      return requisicao
        .then((resposta) => resposta.data && resposta.data.data)
        .catch((resposta) => this.tratarFalha(resposta));
    }

    // Sessão expirada (401) volta para o login.
    tratarFalha(resposta) {
      if (resposta && resposta.status === 401) {
        this.$window.location.href = '/admin/login';
      }
      return this.$q.reject(resposta);
    }

    // Mensagem amigável a partir do erro da API: primeiro erro de campo, senão a mensagem geral.
    mensagemErro(resposta) {
      const erro = resposta && resposta.data && resposta.data.error;
      if (!erro) {
        return MENSAGEM_ERRO;
      }
      const detalhes = erro.details ? Object.keys(erro.details).map((campo) => erro.details[campo]) : [];
      return detalhes[0] || erro.message || MENSAGEM_ERRO;
    }

  }

  angular
    .module('luci.core')
    .service('ApiService', ApiService);
})();
