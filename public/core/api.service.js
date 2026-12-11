(() => {
  'use strict';

  const MENSAGEM_ERRO = 'Não foi possível concluir a operação. Tente novamente.';
  const PREFIXO_ADMIN = '/admin';
  const ROTA_LOGIN = '/admin/login';

  // Cliente da API PHP: respostas vêm como {data}; o token CSRF é anexado pelo CsrfInterceptor.
  class ApiService {

    // Dependências injetadas pelo AngularJS.
    static get $inject() {
      return ['$http', '$q', '$window'];
    }

    // Guarda o $http, o $q e o $window usados nas chamadas.
    constructor($http, $q, $window) {
      this.$http = $http;
      this.$q = $q;
      this.$window = $window;
    }

    // GET na API; devolve só o `data` da resposta.
    get(url) {
      return this.responder(this.$http.get(url));
    }

    // Como get, mas devolve o corpo inteiro {data, meta} (meta traz informações extras, ex.: o Mercado Pago na lista de meios).
    getCompleto(url) {
      return this.$http.get(url)
        .then((resposta) => resposta.data || {})
        .catch((resposta) => this.tratarFalha(resposta));
    }

    // Lista paginada no servidor: params vira a query string (valores vazios ficam de fora) e devolve {itens, meta}, com
    // meta = {pagina, porPagina, total}. O get segue devolvendo só o data.
    getPagina(url, params) {
      const filtrados = {};
      Object.keys(params || {}).forEach((chave) => {
        const valor = params[chave];
        if (valor !== null && valor !== undefined && valor !== '') {
          filtrados[chave] = valor;
        }
      });
      return this.$http.get(url, { params: filtrados })
        .then((resposta) => {
          const corpo = resposta.data || {};
          return { itens: corpo.data || [], meta: corpo.meta || { pagina: 1, porPagina: 0, total: 0 } };
        })
        .catch((resposta) => this.tratarFalha(resposta));
    }

    // POST na API (o token CSRF vai pelo interceptor); devolve só o `data`.
    post(url, dados) {
      return this.responder(this.$http.post(url, dados));
    }

    // Como post, mas devolve o corpo inteiro {data, meta} (meta traz avisos, ex.: cotação de frete parcial).
    postCompleto(url, dados) {
      return this.$http.post(url, dados)
        .then((resposta) => resposta.data || {})
        .catch((resposta) => this.tratarFalha(resposta));
    }

    // FormData vai como está: o navegador monta o multipart com o boundary.
    postArquivos(url, formulario) {
      return this.responder(this.$http.post(url, formulario, {
        headers: { 'Content-Type': undefined },
        transformRequest: angular.identity
      }));
    }

    // Extrai o `data` do sucesso e converte a falha em erro com mensagem; 401 no painel volta ao login.
    responder(requisicao) {
      return requisicao
        .then((resposta) => resposta.data && resposta.data.data)
        .catch((resposta) => this.tratarFalha(resposta));
    }

    // Sessão expirada (401) no painel volta para o login; na loja pública a falha segue para quem chamou (toast).
    tratarFalha(resposta) {
      if (resposta && resposta.status === 401 && this.isAreaAdmin()) {
        this.$window.location.href = ROTA_LOGIN;
      }
      return this.$q.reject(resposta);
    }

    // Diz se a página atual é do painel (/admin), onde o 401 manda para o login.
    isAreaAdmin() {
      const caminho = this.$window.location.pathname;
      return caminho === PREFIXO_ADMIN || caminho.indexOf(PREFIXO_ADMIN + '/') === 0;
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
