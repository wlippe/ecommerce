(() => {
  'use strict';

  // <app-minha-conta cliente="ModelUsuario" pedidos="ModelPedido[]" on-aviso="fn(texto, tipo)" on-atualizar="fn(cliente)" on-excluir="fn(dados)">:
  // área da conta do cliente em /conta: resumo (e-mail confirmado, último pedido) e os cartões Meus dados, E-mail, Endereços (<app-conta-enderecos>; a exclusão sobe por on-excluir para a confirmação do container) e Senha.
  // Cada cartão chama a API e avisa pelo toast do container; ao salvar, devolve o cliente atualizado.
  const DDI = '55';

  angular
    .module('luci.minha-conta', ['luci.core', 'luci.status', 'luci.modal', 'luci.conta-enderecos'])
    .component('appMinhaConta', {
      templateUrl: '/public/components/minha-conta/minha-conta.html',
      bindings: {
        cliente: '<',
        pedidos: '<',
        onAviso: '&',
        onAtualizar: '&',
        onExcluir: '&'
      },
      controller: 'MinhaContaController'
    });

  class MinhaContaController {

    // Dependências injetadas pelo Angular.
    static get $inject() {
      return ['$window', 'ApiService', 'ClienteService', 'PedidoService', 'LOJA'];
    }

    // Guarda os serviços e o estado dos formulários da conta.
    constructor($window, ApiService, ClienteService, PedidoService, LOJA) {
      this.loja = LOJA;
      this.$window = $window;
      this.api = ApiService;
      this.urlExportar = ClienteService.urlExportar();
      this.exclusaoAberta = false;
      this.exclusao = { senha: '', confirmacao: '' };
      this.excluindo = false;
      this.clienteService = ClienteService;
      this.pedidoService = PedidoService;
      this.dados = { nome: '', telefone: DDI };
      this.email = { novo: '', senha: '' };
      this.senha = { atual: '', nova: '', confirmacao: '' };
      this.primeiroNome = '';
      this.ultimo = null;
      this.pedidosCarregados = false;
      this.reenviando = false;
      this.salvandoDados = false;
      this.salvandoEmail = false;
      this.salvandoSenha = false;
      // Newsletter (E55)
      this.newsletter = { situacao: 'nao', desde: null };
      this.newsletterAtiva = false;
      this.newsletterCarregada = false;
      this.salvandoNewsletter = false;
    }

    // Carrega a situação da newsletter, se a loja a oferece.
    $onInit() {
      if (!this.loja.temFuncionalidade('newsletter')) {
        return;
      }
      this.clienteService.situacaoNewsletter()
        .then((resposta) => this.aplicarNewsletter(resposta))
        .catch(() => {
          this.newsletterCarregada = false;
        });
    }

    // Newsletter (E55): guarda a situação e o interruptor (inscrito ou aguardando confirmação contam como ligado).
    aplicarNewsletter(resposta) {
      this.newsletter = resposta || { situacao: 'nao', desde: null };
      this.newsletterAtiva = this.newsletter.situacao !== 'nao';
      this.newsletterCarregada = true;
    }

    // Inscreve ou cancela a newsletter; no erro, desfaz o interruptor.
    alternarNewsletter() {
      if (this.salvandoNewsletter) {
        return;
      }
      const ativo = this.newsletterAtiva;
      this.salvandoNewsletter = true;
      this.clienteService.alterarNewsletter(ativo)
        .then((resposta) => {
          this.aplicarNewsletter(resposta);
          const texto = ativo ? 'Inscrição confirmada. Você vai receber as novidades.' : 'Você não receberá mais e-mails de novidades.';
          this.onAviso({ texto: texto, tipo: 'sucesso' });
        })
        .catch((resposta) => {
          this.newsletterAtiva = !ativo;
          this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
        })
        .finally(() => {
          this.salvandoNewsletter = false;
        });
    }

    // Texto da situação da inscrição.
    textoNewsletter() {
      if (this.newsletter.situacao === 'inscrito') {
        const data = this.pedidoService.formatarData(this.newsletter.desde, true).slice(0, 10);
        return 'Inscrito desde ' + data;
      }
      if (this.newsletter.situacao === 'pendente') {
        return 'Aguardando confirmação';
      }
      return 'Não inscrito';
    }

    // Classe do selo da situação da inscrição.
    classeNewsletter() {
      if (this.newsletter.situacao === 'inscrito') {
        return 'ok';
      }
      if (this.newsletter.situacao === 'pendente') {
        return 'orange';
      }
      return 'arquivado';
    }

    // Diz se a nova senha e a confirmação batem.
    isSenhasIguais() {
      return this.senha.nova === this.senha.confirmacao;
    }

    // Pede novo e-mail de confirmação da conta.
    reenviar() {
      this.reenviando = true;
      this.clienteService.reenviarVerificacao()
        .then(() => this.onAviso({ texto: 'Enviamos um novo link de confirmação para o seu e-mail.', tipo: 'sucesso' }))
        .catch((resposta) => this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' }))
        .finally(() => {
          this.reenviando = false;
        });
    }

    // Salva nome e telefone (só DDD e número) e avisa o container.
    salvarDados() {
      const telefone = this.pedidoService.telefoneSemDdi(this.dados.telefone);
      this.salvandoDados = true;
      this.clienteService.alterarDados({ nome: this.dados.nome, telefone: telefone === DDI ? null : telefone })
        .then((cliente) => {
          this.onAtualizar({ cliente: cliente });
          this.onAviso({ texto: 'Dados salvos.', tipo: 'sucesso' });
        })
        .catch((resposta) => this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' }))
        .finally(() => {
          this.salvandoDados = false;
        });
    }

    // Pede a troca de e-mail e recarrega o cliente; a troca vale só no clique do link.
    salvarEmail() {
      this.salvandoEmail = true;
      this.clienteService.alterarEmail({ email: this.email.novo, senha_atual: this.email.senha })
        .then(() => this.clienteService.atual())
        .then((cliente) => {
          this.email = { novo: '', senha: '' };
          this.onAtualizar({ cliente: cliente });
          this.onAviso({ texto: 'Enviamos um link para o novo e-mail. A troca só vale depois do clique.', tipo: 'sucesso' });
        })
        .catch((resposta) => this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' }))
        .finally(() => {
          this.salvandoEmail = false;
        });
    }

    // Abre o modal de exclusão com os campos limpos.
    abrirExclusao() {
      this.exclusao = { senha: '', confirmacao: '' };
      this.exclusaoAberta = true;
    }

    // Fecha o modal de exclusão.
    fecharExclusao() {
      this.exclusaoAberta = false;
    }

    // Diz se a senha foi digitada e a palavra EXCLUIR confirmada.
    isExclusaoPronta() {
      return !!this.exclusao.senha && this.exclusao.confirmacao === 'EXCLUIR';
    }

    // No sucesso a sessão já foi encerrada: vai para a vitrine com o aviso. No erro o modal continua aberto e o toast avisa.
    excluirConta() {
      if (this.excluindo || !this.isExclusaoPronta()) {
        return;
      }
      this.excluindo = true;
      this.clienteService.excluirConta({ senha_atual: this.exclusao.senha, confirmacao: this.exclusao.confirmacao })
        .then(() => {
          this.$window.location.href = '/?conta=excluida';
        })
        .catch((resposta) => {
          this.excluindo = false;
          this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
        });
    }

    // Troca a senha quando a confirmação bate e limpa o formulário.
    salvarSenha() {
      if (!this.isSenhasIguais()) {
        return;
      }
      this.salvandoSenha = true;
      this.clienteService.alterarSenha({ senha_atual: this.senha.atual, senha: this.senha.nova, confirmacao: this.senha.confirmacao })
        .then(() => {
          this.senha = { atual: '', nova: '', confirmacao: '' };
          this.onAviso({ texto: 'Senha alterada. Os outros navegadores foram desconectados.', tipo: 'sucesso' });
        })
        .catch((resposta) => this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' }))
        .finally(() => {
          this.salvandoSenha = false;
        });
    }

  }

  angular
    .module('luci.minha-conta')
    .controller('MinhaContaController', MinhaContaController);
})();
