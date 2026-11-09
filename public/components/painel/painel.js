(() => {
  'use strict';

  const SECOES = {
    dashboard: 'Visão geral',
    produtos: 'Cadastro de produtos',
    estoque: 'Controle de estoque',
    atributos: 'Opções de produto',
    transportadoras: 'Transportadoras',
    pagamentos: 'Pagamentos',
    pedidos: 'Pedidos',
    emails: 'E-mails',
    visual: 'Personalizar site',
    paginas: 'Páginas',
    auditoria: 'Auditoria'
  };

  const OPCOES = ['tamanhos', 'cores', 'modelagens'];

  const MENSAGENS_OPCAO = {
    tamanhos: 'Tamanhos salvos.',
    cores: 'Cores salvas.',
    modelagens: 'Modelagens salvas.'
  };

  angular
    .module('luci.painel-view', ['luci.core'])
    .component('appPainel', {
      templateUrl: '/public/components/painel/painel.html',
      controller: 'PainelController'
    });

  class PainelController {

    static get $inject() {
      return ['$scope', '$location', '$window', '$q', 'ApiService', 'PainelService', 'ProdutoService', 'EstoqueService', 'AtributoService', 'BannerService', 'LojaService', 'FreteService', 'PagamentoService', 'PedidoService'];
    }

    constructor($scope, $location, $window, $q, ApiService, PainelService, ProdutoService, EstoqueService, AtributoService, BannerService, LojaService, FreteService, PagamentoService, PedidoService) {
      this.$location = $location;
      this.$window = $window;
      this.$q = $q;
      this.api = ApiService;
      this.painelService = PainelService;
      this.produtoService = ProdutoService;
      this.estoqueService = EstoqueService;
      this.atributoService = AtributoService;
      this.bannerService = BannerService;
      this.lojaService = LojaService;
      this.freteService = FreteService;
      this.pagamentoService = PagamentoService;
      this.pedidoService = PedidoService;

      this.produtos = [];
      this.produtosRecentes = [];
      this.variacoes = [];
      this.resumo = {};
      this.alertas = { total: 0, itens: [] };
      this.pedidoParaAbrir = null;

      this.tamanhos = [];
      this.cores = [];
      this.modelagens = [];
      this.banner = null;
      this.loja = null;
      this.transportadoras = [];
      this.contas = [];
      this.recebimentos = [];

      this.usuario = null;
      this.iniciais = 'AD';

      this.secao = 'dashboard';
      this.titulo = SECOES.dashboard;
      this.menuAberto = false;
      this.modais = { produto: false, estoque: false, tamanhos: false, modelagens: false, cores: false, conta: false, confirmar: false };
      // Pedido de confirmação aberto no <app-modal-confirm>: {titulo, mensagem, detalhe, botao?, icone?, perigo?, executar()}.
      this.confirmacao = null;
      this.produtoEmEdicao = null;
      this.variacaoEmAjuste = null;
      this.notificacao = null;

      $scope.$on('$locationChangeSuccess', () => this.lerSecao());
    }

    $onInit() {
      this.lerSecao();
      this.carregarDados();
      OPCOES.forEach((tipo) => this.carregarOpcao(tipo));
      this.carregarTransportadoras();
      this.carregarPagamentos();
      this.bannerService.obter().then((banner) => {
        this.banner = banner;
      }).catch((resposta) => this.avisarErro(resposta));
      this.lojaService.obterCompleta().then((loja) => {
        this.loja = loja;
      }).catch((resposta) => this.avisarErro(resposta));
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

    carregarTransportadoras() {
      return this.freteService.listarTransportadoras().then((lista) => {
        this.transportadoras = lista;
      }).catch((resposta) => this.avisarErro(resposta));
    }

    // Contas e meios mudam juntos: a tabela de meios mostra a conta de cada um.
    carregarPagamentos() {
      return this.$q.all([this.pagamentoService.listarContas(), this.pagamentoService.listarRecebimentos()]).then((respostas) => {
        this.contas = respostas[0];
        this.recebimentos = respostas[1];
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

    // Alerta da Visão geral: vai para Pedidos e abre o pedido (objeto novo a cada pedido, para o $onChanges da seção disparar).
    abrirPedido(id) {
      this.pedidoParaAbrir = { id: id };
      this.ir('pedidos');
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
      if (nome === 'confirmar') {
        this.confirmacao = null;
      }
    }

    // Toda exclusão (e toda ação do pedido) passa pelo modal de confirmação; executar() devolve a promessa da ação.
    pedirConfirmacao(confirmacao) {
      this.confirmacao = confirmacao;
      this.abrirModal('confirmar');
    }

    // No sucesso fecha o modal e recarrega as listas; no erro o toast avisa e o modal continua aberto.
    confirmar() {
      if (!this.confirmacao) {
        return this.$q.when();
      }
      return this.confirmacao.executar().then(() => {
        this.modais.confirmar = false;
        this.carregarDados();
      });
    }

    excluirProduto(produto) {
      this.pedirConfirmacao({
        titulo: 'Excluir produto',
        mensagem: 'Excluir o produto "' + produto.nome + '"?',
        detalhe: 'O estoque, o histórico de movimentações e as imagens dele também serão excluídos. Esta ação não pode ser desfeita. '
          + 'Produto já vendido não pode ser excluído: arquive-o.',
        executar: () => this.executar(this.produtoService.remover(produto), 'Produto excluído.')
      });
    }

    excluirVariacao(variacao) {
      this.pedirConfirmacao({
        titulo: 'Excluir estoque',
        mensagem: 'Excluir o estoque de "' + variacao.nomeProduto + '" na cor ' + variacao.cor + ', tamanho ' + variacao.tamanho + '?',
        detalhe: 'A quantidade atual (' + variacao.quantidade + ' un.) e o histórico de movimentações desta linha também serão excluídos. '
          + 'Esta ação não pode ser desfeita. Variação já vendida não pode ser excluída.',
        executar: () => this.executar(this.estoqueService.remover(variacao), 'Estoque excluído.')
      });
    }

    excluirTransportadora(transportadora) {
      this.pedirConfirmacao({
        titulo: 'Excluir transportadora',
        mensagem: 'Excluir a transportadora "' + transportadora.nome + '"?',
        detalhe: 'Ela deixa de aparecer no cálculo do frete. Esta ação não pode ser desfeita.',
        executar: () => this.executar(this.freteService.removerTransportadora(transportadora), 'Transportadora excluída.')
          .then(() => this.carregarTransportadoras())
      });
    }

    excluirConta(conta) {
      this.pedirConfirmacao({
        titulo: 'Excluir conta bancária',
        mensagem: 'Excluir a conta de "' + conta.titular + '" (' + conta.banco + ')?',
        detalhe: 'Os pedidos já feitos guardam a chave PIX da época. Esta ação não pode ser desfeita.',
        executar: () => this.executar(this.pagamentoService.removerConta(conta), 'Conta bancária excluída.')
          .then(() => this.carregarPagamentos())
      });
    }

    excluirRecebimento(recebimento) {
      this.pedirConfirmacao({
        titulo: 'Excluir meio de pagamento',
        mensagem: 'Excluir o meio de pagamento "' + recebimento.nome + '"?',
        detalhe: 'Ele deixa de aparecer no checkout; os pedidos já feitos não mudam. Esta ação não pode ser desfeita.',
        executar: () => this.executar(this.pagamentoService.removerRecebimento(recebimento), 'Meio de pagamento excluído.')
          .then(() => this.carregarPagamentos())
      });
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

    // tipo: 'sucesso' ou 'erro' (cor do toast).
    avisar(texto, tipo) {
      this.notificacao = { tipo: tipo || 'erro', texto: texto };
    }

    // O 401 já leva ao login pelo ApiService; qualquer outra falha vira toast de erro.
    avisarErro(resposta) {
      if (resposta && resposta.status === 401) {
        return;
      }
      this.avisar(this.api.mensagemErro(resposta), 'erro');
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

    // O modal envia uma requisição por item; se uma falhar, a lista é recarregada com o que já foi gravado.
    salvarOpcao(tipo, item) {
      return this.executar(this.atributoService.salvar(tipo, item)).catch((resposta) => {
        this.atualizarOpcao(tipo);
        return this.$q.reject(resposta);
      });
    }

    removerOpcao(tipo, item) {
      return this.executar(this.atributoService.remover(tipo, item)).catch((resposta) => {
        this.atualizarOpcao(tipo);
        return this.$q.reject(resposta);
      });
    }

    concluirOpcoes(tipo) {
      this.modais[tipo] = false;
      this.avisar(MENSAGENS_OPCAO[tipo], 'sucesso');
      this.atualizarOpcao(tipo);
    }

    // Renomear cor ou tamanho muda os nomes exibidos nos produtos e no estoque.
    atualizarOpcao(tipo) {
      this.carregarOpcao(tipo);
      this.carregarDados();
    }

    // Com id altera o próprio registro; sem id é Adicionar. Em erro o toast avisa e o modal continua aberto.
    salvarTransportadora(transportadora) {
      const mensagem = transportadora.id ? 'Transportadora atualizada.' : 'Transportadora adicionada.';
      return this.executar(this.freteService.salvarTransportadora(transportadora), mensagem).then(() => this.carregarTransportadoras());
    }

    // Com id altera o próprio registro; sem id é Adicionar. Em erro o toast avisa e o modal continua aberto.
    salvarConta(conta) {
      const mensagem = conta.id ? 'Conta bancária atualizada.' : 'Conta bancária adicionada.';
      return this.executar(this.pagamentoService.salvarConta(conta), mensagem).then(() => this.carregarPagamentos());
    }

    salvarRecebimento(recebimento) {
      const mensagem = recebimento.id ? 'Meio de pagamento atualizado.' : 'Meio de pagamento adicionado.';
      return this.executar(this.pagamentoService.salvarRecebimento(recebimento), mensagem).then(() => this.carregarPagamentos());
    }

    salvarBanner(banner) {
      return this.executar(this.bannerService.salvar(banner), 'Banner salvo.').then((salvo) => {
        this.banner = salvo;
      });
    }

    // A página já está com os dados antigos; aplicar() troca a cor e a marca na hora, sem recarregar.
    salvarLoja(dados) {
      return this.executar(this.lojaService.salvar(dados), 'Identidade da loja salva.').then((loja) => {
        this.loja = loja;
        this.lojaService.aplicar(loja);
      });
    }

    salvarFiltros(filtros) {
      return this.executar(this.lojaService.salvarFiltros(filtros), 'Filtros do catálogo salvos.').then((loja) => {
        this.loja = loja;
        this.lojaService.aplicar(loja);
      });
    }

    salvarRedes(dados) {
      return this.executar(this.lojaService.salvarRedes(dados), 'Redes sociais salvas.').then((loja) => {
        this.loja = loja;
        this.lojaService.aplicar(loja);
      });
    }

    // Os dados legais entram na constante LOJA (rodapé e página de contato) sem recarregar.
    salvarLegais(dados) {
      return this.executar(this.lojaService.salvarLegais(dados), 'Dados legais salvos.').then((loja) => {
        this.loja = loja;
        this.lojaService.aplicar(loja);
      });
    }

    salvarCard(card) {
      return this.executar(this.lojaService.salvarCard(card), 'Card do produto salvo.').then((loja) => {
        this.loja = loja;
      });
    }

    salvarModal(modal) {
      return this.executar(this.lojaService.salvarModal(modal), 'Detalhes do produto salvos.').then((loja) => {
        this.loja = loja;
      });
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

    iniciarDuasEtapas() {
      return this.executar(this.painelService.iniciarDuasEtapas());
    }

    // Ativar ou desativar troca a assinatura da sessão: o usuário é relido para o selo e o aviso do painel.
    ativarDuasEtapas(codigo) {
      return this.executar(this.painelService.ativarDuasEtapas(codigo), 'Verificação em duas etapas ativada.').then((codigos) => {
        this.usuario = Object.assign({}, this.usuario, { duasEtapas: true });
        return codigos;
      });
    }

    gerarCodigos(codigo) {
      return this.executar(this.painelService.gerarCodigos(codigo), 'Novos códigos de recuperação gerados.');
    }

    desativarDuasEtapas(dados) {
      return this.executar(this.painelService.desativarDuasEtapas(dados), 'Verificação em duas etapas desativada.').then((usuario) => {
        this.usuario = usuario;
      });
    }

    copiar(texto) {
      this.pedidoService.copiar(texto)
        .then(() => this.avisar('Códigos copiados.', 'sucesso'))
        .catch(() => this.avisar('Não foi possível copiar. Selecione e copie os códigos.', 'erro'));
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
