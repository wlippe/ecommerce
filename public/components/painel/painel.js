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
    clientes: 'Clientes',
    cupons: 'Cupons',
    promocoes: 'Promoções',
    newsletter: 'Newsletter',
    campanhas: 'Campanhas',
    atendimento: 'Atendimento',
    duvidas: 'Dúvidas dos produtos',
    emails: 'E-mails',
    visual: 'Personalizar site',
    home: 'Home da loja',
    paginas: 'Páginas',
    perguntas: 'Perguntas frequentes',
    avaliacoes: 'Avaliações',
    auditoria: 'Auditoria',
    incidentes: 'Incidentes',
    usuarios: 'Usuários',
    relatorios: 'Relatórios',
    funcionalidades: 'Funcionalidades'
  };

  // Seção que usa a área de outra (as perguntas seguem a permissão das Páginas; a home, a do Personalizar site).
  // F03: seção de funcionalidade opcional => chave (a mesma do item do menu); desligada, a seção não abre e seus dados não são pedidos.
  const FUNCIONALIDADE_DA_SECAO = {
    cupons: 'cupons', promocoes: 'promocoes', newsletter: 'newsletter', campanhas: 'campanhas',
    home: 'home', paginas: 'paginas', perguntas: 'perguntas', avaliacoes: 'avaliacoes', duvidas: 'duvidas', atendimento: 'atendimento',
    clientes: 'clientes', relatorios: 'relatorios', incidentes: 'incidentes'
  };
  const AREA_DA_SECAO = { perguntas: 'paginas', home: 'visual', duvidas: 'atendimento' };

  const OPCOES = ['tamanhos', 'cores', 'modelagens', 'categorias'];

  const MENSAGENS_OPCAO = {
    tamanhos: 'Tamanhos salvos.',
    cores: 'Cores salvas.',
    modelagens: 'Modelagens salvas.',
    categorias: 'Categorias salvas.'
  };

  angular
    .module('luci.painel-view', ['luci.core'])
    .component('appPainel', {
      templateUrl: '/public/components/painel/painel.html',
      bindings: { cobrarDuasEtapas: '<' },
      controller: 'PainelController'
    });

  class PainelController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$scope', '$location', '$window', '$q', 'ApiService', 'PainelService', 'ProdutoService', 'EstoqueService', 'AtributoService', 'BannerService', 'LojaService', 'FreteService', 'PagamentoService', 'PedidoService'];
    }

    // Guarda os serviços e o estado inicial do painel.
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
      this.chamadoParaAbrir = null;

      this.tamanhos = [];
      this.cores = [];
      this.modelagens = [];
      this.categorias = [];
      this.banner = null;
      this.loja = null;
      this.transportadoras = [];
      this.contas = [];
      this.recebimentos = [];
      this.mercadoPago = null;

      this.usuario = null;
      this.iniciais = 'AD';

      this.secao = 'dashboard';
      this.titulo = SECOES.dashboard;
      this.menuAberto = false;
      this.modais = { produto: false, estoque: false, tamanhos: false, modelagens: false, categorias: false, cores: false, conta: false, confirmar: false };
      // Pedido de confirmação aberto no <app-modal-confirm>: {titulo, mensagem, detalhe, botao?, icone?, perigo?, executar()}.
      this.confirmacao = null;
      this.produtoEmEdicao = null;
      this.variacaoEmAjuste = null;
      this.notificacao = null;

      $scope.$on('$locationChangeSuccess', () => this.lerSecao());
    }

    // Lê a seção do endereço e carrega os dados do painel.
    $onInit() {
      this.lerSecao();
      this.carregarDados();
      // F03: as categorias só são pedidas com a funcionalidade ligada (a lista de funcionalidades chega com o usuário, logo abaixo).
      OPCOES.filter((tipo) => tipo !== 'categorias').forEach((tipo) => this.carregarOpcao(tipo));
      this.painelService.usuarioAtual().then((usuario) => {
        this.usuario = usuario;
        this.iniciais = this.painelService.iniciais(usuario && usuario.nome);
        this.lerSecao();
        this.carregarCategorias();
        this.carregarAreasDoDono();
      }).catch(angular.noop);
    }

    // Gancho da F03.2: depois de ligar ou desligar uma funcionalidade, o usuário é relido (usuario.funcionalidades) para o painel esconder o que sumiu.
    recarregarFuncionalidades() {
      this.painelService.usuarioAtual().then((usuario) => {
        this.usuario = usuario;
        this.carregarCategorias();
      }).catch(angular.noop);
    }

    // Categorias só com a funcionalidade ligada; ao religar, a lista é lida de novo.
    carregarCategorias() {
      if (this.funcionalidadeLigada('categorias')) {
        this.carregarOpcao('categorias');
      }
    }

    // Só o que o papel acessa é pedido: o servidor recusa (403) as áreas do Dono para o Operador, e o toast de erro não deve aparecer.
    carregarAreasDoDono() {
      if (this.podeAcessar('transportadoras')) {
        this.carregarTransportadoras();
      }
      if (this.podeAcessar('pagamentos')) {
        this.carregarPagamentos();
      }
      if (this.podeAcessar('visual')) {
        this.bannerService.obter().then((banner) => {
          this.banner = banner;
        }).catch((resposta) => this.avisarErro(resposta));
        this.lojaService.obterCompleta().then((loja) => {
          this.loja = loja;
        }).catch((resposta) => this.avisarErro(resposta));
      }
    }

    // Só exibição (o servidor confere em toda rota): antes de o usuário chegar, só a Visão geral abre (a seção certa vem em seguida).
    podeAcessar(id) {
      if (!this.usuario) {
        return id === 'dashboard';
      }
      return (this.usuario.areas || []).indexOf(AREA_DA_SECAO[id] || id) >= 0 && this.funcionalidadeLigada(FUNCIONALIDADE_DA_SECAO[id]);
    }

    // F03: sem chave (seção do núcleo) ou sem a lista no usuário, vale; senão a chave precisa estar em usuario.funcionalidades.
    funcionalidadeLigada(chave) {
      if (!chave || !this.usuario || !this.usuario.funcionalidades) {
        return true;
      }
      return this.usuario.funcionalidades.indexOf(chave) >= 0;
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

    // Recarrega a lista de um tipo de opção (tamanhos, cores, modelagens, categorias).
    carregarOpcao(tipo) {
      return this.atributoService.listar(tipo).then((lista) => {
        this[tipo] = lista;
      }).catch((resposta) => this.avisarErro(resposta));
    }

    // Recarrega a lista de transportadoras.
    carregarTransportadoras() {
      return this.freteService.listarTransportadoras().then((lista) => {
        this.transportadoras = lista;
      }).catch((resposta) => this.avisarErro(resposta));
    }

    // Contas e meios mudam juntos: a tabela de meios mostra a conta de cada um.
    carregarPagamentos() {
      return this.$q.all([this.pagamentoService.listarContas(), this.pagamentoService.listarRecebimentos()]).then((respostas) => {
        this.contas = respostas[0];
        this.recebimentos = respostas[1].itens;
        this.mercadoPago = respostas[1].mercadoPago;
      }).catch((resposta) => this.avisarErro(resposta));
    }

    // Define a seção aberta pelo endereço, caindo na visão geral se o papel não a acessa.
    lerSecao() {
      const id = (this.$location.path() || '').replace('/', '');
      this.secao = SECOES[id] && this.podeAcessar(id) ? id : 'dashboard';
      this.titulo = SECOES[this.secao];
    }

    // Navega para a seção, respeitando a permissão do papel.
    ir(id) {
      this.menuAberto = false;
      this.$location.path('/' + (SECOES[id] && this.podeAcessar(id) ? id : 'dashboard'));
      this.lerSecao();
      this.$window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    // Alerta da Visão geral: vai para Pedidos e abre o pedido (objeto novo a cada pedido, para o $onChanges da seção disparar).
    abrirPedido(id) {
      this.pedidoParaAbrir = { id: id };
      this.ir('pedidos');
    }

    // Alerta de atendimento da Visão geral: vai para Atendimento e abre o chamado (objeto novo a cada chamado).
    abrirChamado(id) {
      this.chamadoParaAbrir = { id: id };
      this.ir('atendimento');
    }

    // Abre ou fecha o menu lateral no celular.
    alternarMenu() {
      this.menuAberto = !this.menuAberto;
    }

    // Abre o modal pelo nome.
    abrirModal(nome) {
      this.modais[nome] = true;
    }

    // Fecha o modal pelo nome e limpa o que ele editava.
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

    // Pede a confirmação para excluir o produto.
    excluirProduto(produto) {
      this.pedirConfirmacao({
        titulo: 'Excluir produto',
        mensagem: 'Excluir o produto "' + produto.nome + '"?',
        detalhe: 'O estoque, o histórico de movimentações e as imagens dele também serão excluídos. Esta ação não pode ser desfeita. '
          + 'Produto já vendido não pode ser excluído: arquive-o.',
        executar: () => this.executar(this.produtoService.remover(produto), 'Produto excluído.')
      });
    }

    // Pede a confirmação para excluir o estoque da variação.
    excluirVariacao(variacao) {
      this.pedirConfirmacao({
        titulo: 'Excluir estoque',
        mensagem: 'Excluir o estoque de "' + variacao.nomeProduto + '" na cor ' + variacao.cor + ', tamanho ' + variacao.tamanho + '?',
        detalhe: 'A quantidade atual (' + variacao.quantidade + ' un.) e o histórico de movimentações desta linha também serão excluídos. '
          + 'Esta ação não pode ser desfeita. Variação já vendida não pode ser excluída.',
        executar: () => this.executar(this.estoqueService.remover(variacao), 'Estoque excluído.')
      });
    }

    // Pede a confirmação para excluir a transportadora.
    excluirTransportadora(transportadora) {
      this.pedirConfirmacao({
        titulo: 'Excluir transportadora',
        mensagem: 'Excluir a transportadora "' + transportadora.nome + '"?',
        detalhe: 'Ela deixa de aparecer no cálculo do frete. Esta ação não pode ser desfeita.',
        executar: () => this.executar(this.freteService.removerTransportadora(transportadora), 'Transportadora excluída.')
          .then(() => this.carregarTransportadoras())
      });
    }

    // Pede a confirmação para excluir a conta bancária.
    excluirConta(conta) {
      this.pedirConfirmacao({
        titulo: 'Excluir conta bancária',
        mensagem: 'Excluir a conta de "' + conta.titular + '" (' + conta.banco + ')?',
        detalhe: 'Os pedidos já feitos guardam a chave PIX da época. Esta ação não pode ser desfeita.',
        executar: () => this.executar(this.pagamentoService.removerConta(conta), 'Conta bancária excluída.')
          .then(() => this.carregarPagamentos())
      });
    }

    // Pede a confirmação para excluir o meio de pagamento.
    excluirRecebimento(recebimento) {
      this.pedirConfirmacao({
        titulo: 'Excluir meio de pagamento',
        mensagem: 'Excluir o meio de pagamento "' + recebimento.nome + '"?',
        detalhe: 'Ele deixa de aparecer no checkout; os pedidos já feitos não mudam. Esta ação não pode ser desfeita.',
        executar: () => this.executar(this.pagamentoService.removerRecebimento(recebimento), 'Meio de pagamento excluído.')
          .then(() => this.carregarPagamentos())
      });
    }

    // Abre o modal para cadastrar um produto.
    novoProduto() {
      this.produtoEmEdicao = null;
      this.abrirModal('produto');
    }

    // Abre o modal para editar o produto.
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

    // Grava a movimentação de estoque, fecha o modal e recarrega os dados.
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

    // Remove uma opção de produto; em erro, recarrega a lista e repassa a falha.
    removerOpcao(tipo, item) {
      return this.executar(this.atributoService.remover(tipo, item)).catch((resposta) => {
        this.atualizarOpcao(tipo);
        return this.$q.reject(resposta);
      });
    }

    // Fecha o modal das opções, avisa e recarrega a lista.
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

    // Grava o meio de pagamento e recarrega a lista.
    salvarRecebimento(recebimento) {
      const mensagem = recebimento.id ? 'Meio de pagamento atualizado.' : 'Meio de pagamento adicionado.';
      return this.executar(this.pagamentoService.salvarRecebimento(recebimento), mensagem).then(() => this.carregarPagamentos());
    }

    // Grava o banner e guarda o resultado.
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

    // Grava os filtros do catálogo e aplica na loja.
    salvarFiltros(filtros) {
      return this.executar(this.lojaService.salvarFiltros(filtros), 'Filtros do catálogo salvos.').then((loja) => {
        this.loja = loja;
        this.lojaService.aplicar(loja);
      });
    }

    // Grava as redes sociais e aplica na loja.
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

    // Grava o card do produto no catálogo.
    salvarCard(card) {
      return this.executar(this.lojaService.salvarCard(card), 'Card do produto salvo.').then((loja) => {
        this.loja = loja;
      });
    }

    // Grava a página de detalhes do produto.
    salvarModal(modal) {
      return this.executar(this.lojaService.salvarModal(modal), 'Detalhes do produto salvos.').then((loja) => {
        this.loja = loja;
      });
    }

    // Altera o nome do usuário logado e refaz as iniciais.
    salvarNome(nome) {
      return this.executar(this.painelService.alterarNome(nome), 'Nome atualizado.').then((usuario) => {
        this.usuario = usuario;
        this.iniciais = this.painelService.iniciais(usuario && usuario.nome);
      });
    }

    // Altera a senha do usuário logado.
    salvarSenha(senhas) {
      return this.executar(this.painelService.alterarSenha(senhas), 'Senha alterada.');
    }

    // Começa a ativação das duas etapas e devolve o segredo e o QR Code.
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

    // Gera novos códigos de recuperação das duas etapas.
    gerarCodigos(codigo) {
      return this.executar(this.painelService.gerarCodigos(codigo), 'Novos códigos de recuperação gerados.');
    }

    // Desativa as duas etapas e guarda o usuário atualizado.
    desativarDuasEtapas(dados) {
      return this.executar(this.painelService.desativarDuasEtapas(dados), 'Verificação em duas etapas desativada.').then((usuario) => {
        this.usuario = usuario;
      });
    }

    // Copia o texto para a área de transferência e avisa o resultado.
    copiar(texto) {
      this.pedidoService.copiar(texto)
        .then(() => this.avisar('Códigos copiados.', 'sucesso'))
        .catch(() => this.avisar('Não foi possível copiar. Selecione e copie os códigos.', 'erro'));
    }

    // Encerra a sessão e volta para o login.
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
