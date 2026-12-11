(() => {
  'use strict';

  // <app-navbar termo on-buscar="fn(termo)" on-enviar="fn(termo)?" carrinho="unidades" sem-busca="true?" on-aviso="fn(texto, tipo)" modo="admin?" voltar-href voltar-texto rotulo>:
  // topo da loja com a marca, a busca, a conta do cliente (Entrar, ou o nome com "Meus pedidos", "Sair" e o reenvio da
  // confirmação do e-mail, avisado por on-aviso) e o carrinho; no modo admin, o link de volta e o rótulo da área.
  angular
    .module('luci.navbar', ['luci.core', 'luci.campo-csrf'])
    .component('appNavbar', {
      templateUrl: '/public/components/navbar/navbar.html',
      bindings: {
        termo: '<',
        onBuscar: '&',
        onEnviar: '&?',
        carrinho: '<?',
        semBusca: '@?',
        onAviso: '&',
        modo: '@?',
        voltarHref: '@?',
        voltarTexto: '@?',
        rotulo: '@?'
      },
      controller: 'NavbarController'
    });

  class NavbarController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$window', 'ApiService', 'ClienteService', 'LOJA'];
    }

    // Guarda os serviços e começa sem cliente identificado.
    constructor($window, ApiService, ClienteService, LOJA) {
      this.$window = $window;
      this.api = ApiService;
      this.clienteService = ClienteService;
      this.loja = LOJA;
      this.valor = '';
      this.admin = false;
      this.cliente = null;
      this.clienteCarregado = false;
      this.primeiroNome = '';
      this.linkEntrar = '/conta/entrar';
      this.reenviando = false;
    }

    // Acompanha o termo da busca e o modo administrador.
    $onChanges(mudancas) {
      if (mudancas.termo) {
        this.valor = this.termo || '';
      }
      if (mudancas.modo) {
        this.admin = this.modo === 'admin';
      }
    }

    // Na loja, descobre o cliente logado; sem login a API responde 401 sem criar sessão e fica o "Entrar".
    $onInit() {
      if (this.admin) {
        return;
      }
      const voltar = this.clienteService.voltarAtual(this.$window.location);
      if (voltar) {
        this.linkEntrar = '/conta/entrar?voltar=' + encodeURIComponent(voltar);
      }
      this.clienteService.atual()
        .then((cliente) => {
          this.cliente = cliente;
          this.primeiroNome = this.clienteService.primeiroNome(cliente);
        })
        .catch(angular.noop)
        .finally(() => {
          this.clienteCarregado = true;
        });
    }

    // A busca aparece só na loja, com o filtro ligado e sem o atributo sem-busca.
    mostrarBusca() {
      return !this.admin && this.loja.filtros.busca && this.semBusca !== 'true';
    }

    // Avisa o container a cada mudança do campo de busca.
    alterou() {
      this.onBuscar({ termo: this.valor });
    }

    // Enter: com on-enviar (página do produto) só ele roda; sem ele, a busca vale como a digitada.
    enviar() {
      if (this.onEnviar) {
        this.onEnviar({ termo: this.valor });
      } else {
        this.alterou();
      }
    }

    // Pede um novo link de confirmação do e-mail e avisa o resultado.
    reenviar() {
      this.reenviando = true;
      this.clienteService.reenviarVerificacao()
        .then(() => this.onAviso({ texto: 'Enviamos um novo link de confirmação para o seu e-mail.', tipo: 'sucesso' }))
        .catch((resposta) => this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' }))
        .finally(() => {
          this.reenviando = false;
        });
    }

  }

  angular
    .module('luci.navbar')
    .controller('NavbarController', NavbarController);
})();
