(() => {
  'use strict';

  // <app-login>: tela de acesso. O caminho escolhe o formulário (entrar, código das duas etapas, recuperar ou redefinir a senha)
  // e a query string (?erro=..., ?enviado=1, ?senha=redefinida) vira o aviso exibido no toast.
  const PAGINAS = {
    '/admin/recuperar-senha': { id: 'recuperar', titulo: 'Recuperar senha · Administração' },
    '/admin/redefinir-senha': { id: 'redefinir', titulo: 'Nova senha · Administração' },
    '/admin/login/codigo': { id: 'codigo', titulo: 'Verificação · Administração' }
  };
  const PAGINA_LOGIN = { id: 'login', titulo: 'Entrar · Administração' };

  const AVISO_ERRO_INTERNO = { tipo: 'erro', texto: 'Não foi possível concluir agora. Tente novamente em instantes.' };

  const AVISOS = {
    login: {
      'erro=1': { tipo: 'erro', texto: 'Não foi possível entrar. Verifique seus dados.' },
      'erro=sessao': { tipo: 'erro', texto: 'Sua sessão expirou. Tente entrar novamente.' },
      'erro=bloqueado': { tipo: 'erro', texto: 'Muitas tentativas sem sucesso. Aguarde 15 minutos e tente novamente.' },
      'erro=interno': AVISO_ERRO_INTERNO,
      'erro=expirado': { tipo: 'erro', texto: 'O tempo para digitar o código terminou. Entre novamente.' },
      'erro=tentativas': { tipo: 'erro', texto: 'Muitos códigos incorretos. Entre novamente.' },
      'senha=redefinida': { tipo: 'sucesso', texto: 'Senha redefinida. Entre com a nova senha.' }
    },
    codigo: {
      'erro=1': { tipo: 'erro', texto: 'Código incorreto. Confira o horário do celular e use um código novo.' },
      'erro=bloqueado': { tipo: 'erro', texto: 'Muitas tentativas sem sucesso. Aguarde 15 minutos e tente novamente.' },
      'erro=interno': AVISO_ERRO_INTERNO
    },
    recuperar: {
      'enviado=1': { tipo: 'sucesso', texto: 'Se o e-mail estiver cadastrado, você vai receber em instantes um link para criar uma nova senha.' },
      'erro=link': { tipo: 'erro', texto: 'O link de redefinição é inválido ou expirou. Peça um novo abaixo.' },
      'erro=interno': AVISO_ERRO_INTERNO
    },
    redefinir: {
      'erro=senha': { tipo: 'erro', texto: 'A senha precisa ter de 8 a 72 caracteres, com letra maiúscula, minúscula e número, e as duas devem ser iguais.' },
      'erro=falha': { tipo: 'erro', texto: 'Não foi possível salvar a nova senha. Tente novamente.' }
    }
  };
  const AVISO_SEM_TOKEN = { tipo: 'erro', texto: 'Link de redefinição incompleto. Peça um novo link.' };

  angular
    .module('luci.login', ['luci.navbar', 'luci.footer', 'luci.login-intro', 'luci.login-form', 'luci.login-codigo', 'luci.recuperar-senha', 'luci.redefinir-senha', 'luci.toast'])
    .component('appLogin', {
      templateUrl: '/public/components/login/login.html',
      controller: 'LoginController'
    });

  class LoginController {

    // Dependências injetadas pelo Angular.
    static get $inject() {
      return ['$window'];
    }

    // Guarda a janela para ler endereço e título.
    constructor($window) {
      this.$window = $window;
    }

    // Escolhe a tela pelo caminho, lê o token e o aviso da query string e ajusta o título.
    $onInit() {
      const pagina = PAGINAS[this.$window.location.pathname] || PAGINA_LOGIN;
      const parametros = new URLSearchParams(this.$window.location.search);
      this.pagina = pagina.id;
      this.token = parametros.get('token') || '';
      this.aviso = this.lerAviso(AVISOS[pagina.id], parametros);
      if (this.pagina === 'redefinir' && !this.token) {
        this.aviso = AVISO_SEM_TOKEN;
      }
      this.$window.document.title = pagina.titulo;
    }

    // Acha o aviso que corresponde aos parâmetros da URL, ou null.
    lerAviso(avisos, parametros) {
      const codigo = Object.keys(avisos).find((chave) => {
        const partes = chave.split('=');
        return parametros.get(partes[0]) === partes[1];
      });
      return codigo ? avisos[codigo] : null;
    }

  }

  angular
    .module('luci.login')
    .controller('LoginController', LoginController);
})();
