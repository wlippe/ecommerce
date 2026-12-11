(() => {
  'use strict';

  // <app-conta>: telas de acesso do cliente na loja. O caminho escolhe o formulário (entrar, cadastro, confirmação ou troca do e-mail,
  // recuperar ou redefinir a senha) e a query string (?erro=..., ?cadastro=1, ?verificado=1...) vira o aviso do toast.
  const PAGINAS = {
    '/conta/entrar': { id: 'entrar', titulo: 'Entrar' },
    '/conta/cadastro': { id: 'cadastro', titulo: 'Criar conta' },
    '/conta/verificar': { id: 'verificar', titulo: 'Confirmar e-mail' },
    '/conta/confirmar-email': { id: 'confirmar-email', titulo: 'Trocar e-mail' },
    // E51: descadastro dos avisos de reposição pelo link do e-mail (sem login)
    '/conta/aviso/cancelar': { id: 'aviso', titulo: 'Cancelar avisos de reposição' },
    // E55: confirmação da inscrição na newsletter pelo link do e-mail (sem login)
    '/newsletter/confirmar': { id: 'newsletter', titulo: 'Confirmar inscrição' },
    // E55: descadastro da newsletter pelo link de qualquer e-mail (sem login)
    '/newsletter/descadastrar': { id: 'descadastro', titulo: 'Cancelar inscrição' },
    '/conta/recuperar-senha': { id: 'recuperar', titulo: 'Recuperar senha' },
    '/conta/redefinir-senha': { id: 'redefinir', titulo: 'Nova senha' }
  };

  const AVISO_ERRO_INTERNO = { tipo: 'erro', texto: 'Não foi possível concluir agora. Tente novamente em instantes.' };
  const AVISO_SENHA = { tipo: 'erro', texto: 'A senha precisa ter de 8 a 72 caracteres, com letra maiúscula, minúscula e número, e as duas devem ser iguais.' };

  const AVISOS = {
    entrar: {
      'erro=1': { tipo: 'erro', texto: 'Não foi possível entrar. Verifique seu e-mail e sua senha.' },
      'erro=sessao': { tipo: 'erro', texto: 'Sua sessão expirou. Tente novamente.' },
      'erro=bloqueado': { tipo: 'erro', texto: 'Muitas tentativas sem sucesso. Aguarde 15 minutos e tente novamente.' },
      'erro=interno': AVISO_ERRO_INTERNO,
      'cadastro=1': { tipo: 'sucesso', texto: 'Enviamos um link para confirmar seu e-mail. Entre com seu e-mail e senha para continuar.' },
      'senha=redefinida': { tipo: 'sucesso', texto: 'Senha redefinida. Entre com a nova senha.' }
    },
    cadastro: {
      'erro=nome': { tipo: 'erro', texto: 'Informe seu nome, com até 100 caracteres.' },
      'erro=email': { tipo: 'erro', texto: 'Informe um e-mail válido.' },
      'erro=senha': AVISO_SENHA,
      'erro=bloqueado': { tipo: 'erro', texto: 'Muitos cadastros feitos a partir desta conexão. Tente novamente mais tarde.' },
      'erro=interno': AVISO_ERRO_INTERNO
    },
    verificar: {
      'verificado=1': { tipo: 'sucesso', texto: 'E-mail confirmado.' },
      'erro=link': { tipo: 'erro', texto: 'O link de confirmação é inválido ou expirou.' },
      'erro=interno': AVISO_ERRO_INTERNO
    },
    'confirmar-email': {
      'confirmado=1': { tipo: 'sucesso', texto: 'E-mail trocado. Entre com o novo e-mail.' },
      'erro=link': { tipo: 'erro', texto: 'O link de confirmação é inválido ou expirou.' },
      'erro=interno': AVISO_ERRO_INTERNO
    },
    aviso: {
      'cancelado=1': { tipo: 'sucesso', texto: 'Avisos de reposição cancelados.' },
      'erro=link': { tipo: 'erro', texto: 'O link é inválido ou já foi usado.' },
      'erro=interno': AVISO_ERRO_INTERNO
    },
    descadastro: {
      'descadastrado=1': { tipo: 'sucesso', texto: 'Inscrição cancelada.' },
      'erro=link': { tipo: 'erro', texto: 'O link é inválido.' },
      'erro=interno': AVISO_ERRO_INTERNO
    },
    recuperar: {
      'enviado=1': { tipo: 'sucesso', texto: 'Se o e-mail estiver cadastrado, você vai receber em instantes um link para criar uma nova senha.' },
      'erro=link': { tipo: 'erro', texto: 'O link de redefinição é inválido ou expirou. Peça um novo abaixo.' },
      'erro=interno': AVISO_ERRO_INTERNO
    },
    redefinir: {
      'erro=senha': AVISO_SENHA,
      'erro=falha': { tipo: 'erro', texto: 'Não foi possível salvar a nova senha. Tente novamente.' }
    }
  };
  const AVISO_SEM_TOKEN = { tipo: 'erro', texto: 'Link incompleto. Confira o endereço recebido por e-mail.' };

  angular
    .module('luci.conta', ['luci.core', 'luci.navbar', 'luci.footer', 'luci.toast', 'luci.conta-entrar', 'luci.conta-cadastro',
      'luci.conta-verificar', 'luci.recuperar-senha', 'luci.redefinir-senha'])
    .component('appConta', {
      templateUrl: '/public/components/conta/conta.html',
      controller: 'ContaController'
    });

  class ContaController {

    // Serviços injetados no controller.
    static get $inject() {
      return ['$window', 'ApiService', 'CarrinhoService', 'ClienteService', 'LOJA'];
    }

    // Começa sem aviso, cliente nem carrinho.
    constructor($window, ApiService, CarrinhoService, ClienteService, LOJA) {
      this.$window = $window;
      this.api = ApiService;
      this.carrinhoService = CarrinhoService;
      this.clienteService = ClienteService;
      this.loja = LOJA;
      this.notificacao = null;
      this.quantidadeCarrinho = 0;
      this.cliente = null;
      this.reenviando = false;
    }

    // Escolhe a tela pelo caminho, lê token, voltar e aviso da query string e carrega o carrinho.
    $onInit() {
      const local = this.$window.location;
      const pagina = PAGINAS[local.pathname] || PAGINAS['/conta/entrar'];
      const parametros = new URLSearchParams(local.search);
      this.pagina = pagina.id;
      this.token = parametros.get('token') || '';
      this.voltar = this.lerVoltar(parametros.get('voltar'));
      this.situacao = this.lerSituacao(parametros);
      this.notificacao = this.lerAviso(AVISOS[pagina.id], parametros);
      const precisaToken = this.pagina === 'redefinir' || ((this.pagina === 'verificar' || this.pagina === 'confirmar-email' || this.pagina === 'aviso' || this.pagina === 'newsletter' || this.pagina === 'descadastro') && this.situacao === 'sem-token');
      if (precisaToken && !this.token && !this.notificacao) {
        this.notificacao = AVISO_SEM_TOKEN;
      }
      this.$window.document.title = pagina.titulo + ' · ' + this.loja.nome;

      this.carrinhoService.listar().then((itens) => {
        this.quantidadeCarrinho = this.carrinhoService.contar(itens);
      }).catch(angular.noop);

      // Na confirmação, saber se há cliente logado decide entre "Reenviar e-mail" e "Entrar".
      if (this.pagina === 'verificar') {
        this.clienteService.atual().then((cliente) => {
          this.cliente = cliente;
        }).catch(angular.noop);
      }
    }

    // Situação da tela de confirmação: com token, o botão de confirmar; depois, sucesso ou erro.
    lerSituacao(parametros) {
      if (parametros.get('verificado') === '1' || parametros.get('confirmado') === '1' || parametros.get('cancelado') === '1' || parametros.get('descadastrado') === '1') {
        return 'verificado';
      }
      if (parametros.get('erro')) {
        return 'erro';
      }
      if (parametros.get('token')) {
        return 'confirmar';
      }
      return 'sem-token';
    }

    // Só caminho interno vai para o formulário; o servidor confere de novo (nunca painel ou API).
    lerVoltar(voltar) {
      if (!voltar || voltar.indexOf('/') !== 0 || voltar.indexOf('//') === 0) {
        return '';
      }
      return voltar;
    }

    // Aviso do toast que corresponde à query string da tela, ou null.
    lerAviso(avisos, parametros) {
      const codigo = Object.keys(avisos).find((chave) => {
        const partes = chave.split('=');
        return parametros.get(partes[0]) === partes[1];
      });
      return codigo ? avisos[codigo] : null;
    }

    // tipo: 'sucesso' ou 'erro' (cor do toast).
    avisar(texto, tipo) {
      this.notificacao = { tipo: tipo || 'erro', texto: texto };
    }

    // Pede novo link de confirmação do e-mail da conta.
    reenviar() {
      this.reenviando = true;
      this.clienteService.reenviarVerificacao()
        .then(() => this.avisar('Enviamos um novo link de confirmação para o seu e-mail.', 'sucesso'))
        .catch((resposta) => this.avisar(this.api.mensagemErro(resposta), 'erro'))
        .finally(() => {
          this.reenviando = false;
        });
    }

  }

  angular
    .module('luci.conta')
    .controller('ContaController', ContaController);
})();
