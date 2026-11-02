(() => {
  'use strict';

  const SECOES = {
    dashboard: 'Visão geral',
    produtos: 'Cadastro de produtos',
    estoque: 'Controle de estoque',
    atributos: 'Tamanhos e cores',
    conta: 'Minha conta'
  };

  const OPCOES = ['tamanhos', 'cores', 'modelos'];

  const MENSAGENS_OPCAO = {
    tamanhos: { salvo: 'Tamanho salvo.', removido: 'Tamanho removido.' },
    cores: { salvo: 'Cor salva.', removido: 'Cor removida.' },
    modelos: { salvo: 'Modelagem salva.', removido: 'Modelagem removida.' }
  };

  angular
    .module('luci.painel-view', ['luci.core'])
    .component('appPainel', {
      templateUrl: '/public/components/painel/painel.html',
      controller: 'PainelController'
    });

  class PainelController {

    static get $inject() {
      return ['$scope', '$location', '$window', '$q', 'ApiService', 'PainelService', 'ProdutoService', 'EstoqueService', 'AtributoService'];
    }

    constructor($scope, $location, $window, $q, ApiService, PainelService, ProdutoService, EstoqueService, AtributoService) {
      this.$location = $location;
      this.$window = $window;
      this.$q = $q;
      this.api = ApiService;
      this.painelService = PainelService;
      this.produtoService = ProdutoService;
      this.estoqueService = EstoqueService;
      this.atributoService = AtributoService;

      this.produtos = [];
      this.produtosRecentes = [];
      this.variacoes = [];
      this.resumo = {};
      this.alertas = { total: 0, itens: [] };

      this.tamanhos = [];
      this.cores = [];
      this.modelos = [];

      this.usuario = null;
      this.iniciais = 'AD';

      this.secao = 'dashboard';
      this.titulo = SECOES.dashboard;
      this.menuAberto = false;
      this.modais = { produto: false, estoque: false, atributos: false };
      this.produtoEmEdicao = null;
      this.variacaoEmAjuste = null;
      this.notificacao = null;

      $scope.$on('$locationChangeSuccess', () => this.lerSecao());
    }

    $onInit() {
      this.lerSecao();
      this.carregarDados();
      OPCOES.forEach((tipo) => this.carregarOpcao(tipo));
      this.painelService.usuarioAtual().then((usuario) => {
        this.usuario = usuario;
        this.iniciais = this.painelService.iniciais(usuario && usuario.nome);
      }).catch(angular.noop);
    }

    // Produtos, estoque, resumo e alertas mudam juntos a cada cadastro ou movimentação.
    carregarDados() {
      return this.$q.all([
        this.produtoService.listar(),
        this.painelService.recentes(),
        this.estoqueService.listar(),
        this.painelService.resumo(),
        this.painelService.alertas()
      ]).then((respostas) => {
        this.produtos = respostas[0];
        this.produtosRecentes = respostas[1];
        this.variacoes = respostas[2];
        this.resumo = respostas[3] || {};
        this.alertas = respostas[4];
      }).catch((resposta) => this.avisarErro(resposta));
    }

    carregarOpcao(tipo) {
      return this.atributoService.listar(tipo).then((lista) => {
        this[tipo] = lista;
      }).catch((resposta) => this.avisarErro(resposta));
    }

    lerSecao() {
      const id = (this.$location.path() || '').replace('/', '');
      this.secao = SECOES[id] ? id : 'dashboard';
      this.titulo = SECOES[this.secao];
    }

    ir(id) {
      this.menuAberto = false;
      this.$location.path('/' + (SECOES[id] ? id : 'dashboard'));
      this.lerSecao();
      this.$window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    alternarMenu() {
      this.menuAberto = !this.menuAberto;
    }

    abrirModal(nome) {
      this.modais[nome] = true;
    }

    fecharModal(nome) {
      this.modais[nome] = false;
      if (nome === 'produto') {
        this.produtoEmEdicao = null;
      }
      if (nome === 'estoque') {
        this.variacaoEmAjuste = null;
      }
    }

    novoProduto() {
      this.produtoEmEdicao = null;
      this.abrirModal('produto');
    }

    editarProduto(produto) {
      this.produtoEmEdicao = produto;
      this.abrirModal('produto');
    }

    // "Ajustar" de uma linha do estoque abre o modal já preenchido; sem variação, abre em branco.
    movimentar(variacao) {
      this.variacaoEmAjuste = variacao || null;
      this.abrirModal('estoque');
    }

    // tipo: 'sucesso', 'alerta', 'erro' ou 'info' (cor do toast).
    avisar(texto, tipo) {
      this.notificacao = { tipo: tipo || 'info', texto: texto };
    }

    // Dado recusado pela regra (422) ou em uso (409) é alerta; o resto é erro.
    avisarErro(resposta) {
      const status = resposta && resposta.status;
      if (status === 401) {
        return;
      }
      let tipo = 'erro';
      if (status === 422 || status === 409) {
        tipo = 'alerta';
      }
      this.avisar(this.api.mensagemErro(resposta), tipo);
    }

    // As ações devolvem a promessa para o modal saber se pode limpar o formulário.
    executar(promessa, mensagem) {
      return promessa.then((resultado) => {
        if (mensagem) {
          this.avisar(mensagem, 'sucesso');
        }
        return resultado;
      }).catch((resposta) => {
        this.avisarErro(resposta);
        return this.$q.reject(resposta);
      });
    }

    // Com id é edição dos dados básicos; sem id é cadastro completo (imagens e variações).
    salvarProduto(produto) {
      let requisicao;
      if (produto.id) {
        requisicao = this.executar(this.produtoService.alterar(produto), 'Produto atualizado.');
      } else {
        requisicao = this.executar(this.produtoService.cadastrar(produto), 'Produto cadastrado.');
      }
      return requisicao.then(() => {
        this.modais.produto = false;
        this.carregarDados();
      });
    }

    registrarMovimentacao(movimentacao) {
      return this.executar(this.estoqueService.movimentar(movimentacao), 'Movimentação registrada.').then(() => {
        this.modais.estoque = false;
        this.carregarDados();
      });
    }

    salvarOpcao(tipo, item) {
      return this.executar(this.atributoService.salvar(tipo, item), MENSAGENS_OPCAO[tipo].salvo).then(() => this.atualizarOpcao(tipo));
    }

    removerOpcao(tipo, item) {
      return this.executar(this.atributoService.remover(tipo, item), MENSAGENS_OPCAO[tipo].removido).then(() => this.atualizarOpcao(tipo));
    }

    // Renomear cor ou tamanho muda os nomes exibidos nos produtos e no estoque.
    atualizarOpcao(tipo) {
      this.carregarOpcao(tipo);
      this.carregarDados();
    }

    salvarNome(nome) {
      return this.executar(this.painelService.alterarNome(nome), 'Nome atualizado.').then((usuario) => {
        this.usuario = usuario;
        this.iniciais = this.painelService.iniciais(usuario && usuario.nome);
      });
    }

    salvarSenha(senhas) {
      return this.executar(this.painelService.alterarSenha(senhas), 'Senha alterada.');
    }

    sair() {
      this.painelService.sair()
        .then(() => {
          this.$window.location.href = '/admin/login';
        })
        .catch((resposta) => this.avisarErro(resposta));
    }

  }

  angular
    .module('luci.painel-view')
    .controller('PainelController', PainelController);
})();
