(() => {
  'use strict';

  // Conta do cliente na loja: quem está logado e o reenvio do link de confirmação do e-mail.
  // Entrar, cadastrar, sair e confirmar são formulários nativos (POST com <app-campo-csrf>).
  class ClienteService {

    static get $inject() {
      return ['ApiService'];
    }

    constructor(ApiService) {
      this.api = ApiService;
    }

    // Cliente logado ({id, nome, email, verificado...}); sem login a API responde 401 (sem criar sessão) e a promessa falha.
    atual() {
      return this.api.get('/api/clientes/atual');
    }

    reenviarVerificacao() {
      return this.api.post('/api/clientes/reenviar-verificacao', {});
    }

    primeiroNome(cliente) {
      const nome = String((cliente && cliente.nome) || '').trim();
      return nome.split(/\s+/)[0] || 'Minha conta';
    }

    // Caminho atual para o ?voltar= dos links de entrar e cadastro; nas telas de acesso não há para onde voltar.
    voltarAtual(local) {
      if (local.pathname.indexOf('/conta/') === 0) {
        return '';
      }
      return local.pathname + local.search;
    }

  }

  angular
    .module('luci.core')
    .service('ClienteService', ClienteService);
})();
