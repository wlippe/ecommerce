(() => {
  'use strict';

  const URL_TOKEN = '/api/sessao/token';
  const CABECALHO_TOKEN = 'X-Token-Csrf';
  const CABECALHO_TOKEN_INVALIDO = 'X-Token-Csrf-Invalido';
  const CAMPO_TOKEN = 'token_csrf';
  const METODOS_ESCRITA = ['POST', 'PUT', 'PATCH', 'DELETE'];

  // Token CSRF da sessão: busca só na primeira escrita (navegar não cria sessão) e reaproveita até o servidor recusá-lo.
  class CsrfService {

    // Dependências injetadas pelo AngularJS.
    static get $inject() {
      return ['$injector'];
    }

    // $http vem pelo $injector porque o próprio $http depende do CsrfInterceptor, que depende deste serviço.
    constructor($injector) {
      this.$injector = $injector;
      this.pedido = null;
    }

    // Devolve a promessa do token CSRF, buscando-o só na primeira escrita.
    obter() {
      if (!this.pedido) {
        const $http = this.$injector.get('$http');
        this.pedido = $http.get(URL_TOKEN).then((resposta) => resposta.data.data);
        this.pedido.catch(() => this.limpar());
      }
      return this.pedido;
    }

    // Esquece o token guardado para o próximo pedido buscar outro.
    limpar() {
      this.pedido = null;
    }

    // Nome do cabeçalho HTTP do token.
    getCabecalho() {
      return CABECALHO_TOKEN;
    }

    // Nome do campo de formulário do token.
    getCampo() {
      return CAMPO_TOKEN;
    }

    // Só requisições que escrevem e vão para o próprio domínio levam o token.
    precisaToken(config) {
      const metodo = String(config.method || '').toUpperCase();
      const url = String(config.url || '');
      return METODOS_ESCRITA.indexOf(metodo) > -1 && url.indexOf('/') === 0 && url.indexOf('//') !== 0;
    }

    // Diz se o servidor recusou a requisição por token CSRF inválido (403 com o cabeçalho de aviso).
    isTokenInvalido(resposta) {
      return !!resposta && resposta.status === 403 && typeof resposta.headers === 'function' &&
        resposta.headers(CABECALHO_TOKEN_INVALIDO) === '1';
    }

  }

  // Anexa o token em toda escrita e, se o servidor recusar o token, renova e repete a requisição uma vez.
  class CsrfInterceptor {

    // Dependências injetadas pelo AngularJS.
    static get $inject() {
      return ['$injector', '$q', 'CsrfService'];
    }

    // Guarda o injetor (evita dependência circular com o $http) e o CsrfService.
    constructor($injector, $q, CsrfService) {
      this.$injector = $injector;
      this.$q = $q;
      this.csrfService = CsrfService;

      // O $http chama os interceptadores sem o objeto, então os métodos precisam estar ligados.
      this.request = this.request.bind(this);
      this.responseError = this.responseError.bind(this);
    }

    // Anexa o token CSRF às escritas antes de enviá-las.
    request(config) {
      if (!this.csrfService.precisaToken(config)) {
        return config;
      }
      return this.csrfService.obter().then((token) => {
        config.headers = config.headers || {};
        config.headers[this.csrfService.getCabecalho()] = token;
        return config;
      });
    }

    // Se o token foi recusado, renova e repete a requisição uma vez.
    responseError(resposta) {
      const config = resposta && resposta.config;
      if (!config || config.tokenRenovado || !this.csrfService.isTokenInvalido(resposta)) {
        return this.$q.reject(resposta);
      }
      this.csrfService.limpar();
      config.tokenRenovado = true;
      return this.$injector.get('$http')(config);
    }

  }

  angular
    .module('luci.core')
    .service('CsrfService', CsrfService)
    .service('CsrfInterceptor', CsrfInterceptor)
    .config(['$httpProvider', ($httpProvider) => {
      $httpProvider.interceptors.push('CsrfInterceptor');
    }]);
})();
