(() => {
  'use strict';

  // <app-checkout>: tela /checkout (cliente logado). Guarda o estado das etapas (dados, entrega, pagamento e revisão), o
  // carrinho (sempre o do servidor), a cotação do frete, a chave de idempotência da tentativa e o toast. Os filhos só exibem
  // e emitem as mudanças; o servidor confere tudo de novo ao criar o pedido.
  // Cartão (E25, bloco isolado): com o cartão escolhido, a revisão mostra o Card Payment Brick no lugar de "Finalizar pedido";
  // o envio do Brick cria o pedido com o token. Recusado, a tela passa a pagar o pedido já criado ("Tentar outro cartão",
  // também aberto por /checkout?pedido=N a partir da página do pedido).
  const ETAPAS = [
    { id: 1, rotulo: 'Dados', titulo: 'Seus dados' },
    { id: 2, rotulo: 'Entrega', titulo: 'Entrega' },
    { id: 3, rotulo: 'Pagamento', titulo: 'Forma de pagamento' },
    { id: 4, rotulo: 'Revisão', titulo: 'Revise e finalize' }
  ];
  // Campo do erro 422 do servidor => etapa em que ele é corrigido.
  const ETAPA_DO_CAMPO = {
    nome: 1, email: 1, telefone: 1, cpf: 1,
    cep: 2, logradouro: 2, numero: 2, complemento: 2, bairro: 2, cidade: 2, uf: 2, frete: 2,
    recebimento: 3,
    aceite: 4,
    cartao: 4,
    cupom: 4
  };
  const CHAVE_CEP = 'luci.carrinho.cep';
  const LIMITE_ENDERECOS = 5;
  const DDI = '55';
  const ROTA_CARRINHO = '/carrinho';
  const ROTA_ENTRAR = '/conta/entrar?voltar=' + encodeURIComponent('/checkout');
  const MENSAGEM_SEM_PAGAMENTO = 'Pagamento indisponível no momento.';
  // O aceite depende das páginas de termos e de privacidade que estão ativas (a meta "loja" traz os slugs visíveis).
  const MENSAGENS_ACEITE = {
    ambos: 'Aceite os termos de uso e a política de privacidade para finalizar a compra.',
    termos: 'Aceite os termos de uso para finalizar a compra.',
    privacidade: 'Aceite a política de privacidade para finalizar a compra.'
  };
  const MENSAGEM_REDE = 'Não foi possível falar com a loja. Confira sua conexão e tente de novo.';
  const ELEMENTO_CARTAO = 'checkoutCartao';
  const MENSAGEM_CARTAO_CARREGAR = 'Não foi possível carregar o pagamento com cartão. Recarregue a página ou escolha outra forma de pagamento.';
  const MENSAGEM_CARTAO_RECUSADO = 'O pagamento não foi aprovado. Confira os dados ou use outro cartão.';
  const PEDIDO_AGUARDANDO = 1;

  angular
    .module('luci.checkout', ['luci.core', 'luci.navbar', 'luci.footer', 'luci.toast', 'luci.checkout-dados', 'luci.checkout-entrega',
      'luci.checkout-pagamento', 'luci.checkout-revisao'])
    .component('appCheckout', {
      templateUrl: '/public/components/checkout/checkout.html',
      controller: 'CheckoutController'
    });

  class CheckoutController {

    // Serviços injetados no controller.
    static get $inject() {
      return ['$q', '$window', '$timeout', 'ApiService', 'CarrinhoService', 'ClienteService', 'FreteService', 'PagamentoService', 'PedidoService', 'LOJA'];
    }

    // Começa na etapa 1, carregando, com dados, cotação, cupom e cartão vazios.
    constructor($q, $window, $timeout, ApiService, CarrinhoService, ClienteService, FreteService, PagamentoService, PedidoService, LOJA) {
      this.loja = LOJA;
      this.$q = $q;
      this.$window = $window;
      this.$timeout = $timeout;
      this.api = ApiService;
      this.carrinhoService = CarrinhoService;
      this.clienteService = ClienteService;
      this.freteService = FreteService;
      this.pagamentoService = PagamentoService;
      this.pedidoService = PedidoService;

      this.etapas = ETAPAS;
      this.etapa = 1;
      this.carregando = true;
      this.cliente = null;
      this.itens = [];
      this.quantidade = 0;
      this.subtotal = 0;
      this.subtotalNormal = 0;
      this.descontos = 0;
      this.descontoPagamento = 0;
      this.total = 0;
      // Cupom (E52): o código digitado, a prévia do servidor (null sem cupom) e os totais com ele (só exibição).
      this.codigoCupom = '';
      this.cupom = null;
      this.aplicandoCupom = false;
      this.totais = null;
      // Promoções automáticas (E53) calculadas pelo servidor: {promocoes: [{nome, desconto, freteGratis}], desconto, freteGratis}.
      this.promocoes = { promocoes: [], desconto: 0, freteGratis: false };
      this.freteGratisPor = null;
      // Dados do comprador (telefone com o DDI da máscara) e endereço de entrega.
      this.dados = { nome: '', email: '', telefone: DDI, cpf: null };
      this.endereco = { cep: null, logradouro: '', numero: '', complemento: '', bairro: '', cidade: '', uf: '' };
      // Cotação: opções do CEP cotado (cepCotado), a escolhida (freteCodigo) e o objeto dela (frete).
      this.opcoes = [];
      this.cepCotado = null;
      this.freteCodigo = null;
      this.frete = null;
      // Endereços salvos do cliente, o escolhido (null = outro endereço) e o "Salvar este endereço" do outro endereço.
      this.enderecosSalvos = [];
      this.enderecoSalvoId = null;
      this.salvarEndereco = { marcar: false, apelido: '' };
      this.recalcular = false;
      this.buscando = false;
      this.cotando = false;
      this.recebimentos = [];
      this.recebimentoId = null;
      this.recebimento = null;
      // Chave de idempotência da tentativa e a assinatura (carrinho + dados) para a qual ela foi gerada.
      this.chave = null;
      this.assinaturaChave = null;
      this.enviando = false;
      this.reenviando = false;
      this.aceite = false;
      this.notificacao = null;
      // Cartão: o controlador do Brick montado, o contador de montagens (descarta uma montagem antiga) e o pedido já criado
      // que está sendo pago (modoPedido: a tela mostra só o pagamento dele).
      this.brick = null;
      this.montagem = 0;
      this.montando = false;
      this.pedidoCartao = null;
      this.modoPedido = false;
      this.cobrancaRecusada = null;
    }

    // Abre o pagamento de pedido já criado (?pedido=N) ou carrega conta, carrinho, meios e endereços do checkout.
    $onInit() {
      const pedido = /[?&]pedido=(\d{1,9})(?:&|$)/.exec(this.$window.location.search || '');
      if (pedido) {
        this.iniciarPedido(Number(pedido[1]));
        return;
      }
      this.$q.all([
        this.clienteService.atual(),
        this.carrinhoService.listar(),
        this.pagamentoService.disponiveis().catch((resposta) => {
          this.avisar(this.api.mensagemErro(resposta), 'erro');
          return [];
        }),
        this.loja.temFuncionalidade('enderecos') ? this.clienteService.listarEnderecos().catch(() => []) : []
      ]).then((respostas) => {
        const cliente = respostas[0];
        const itens = respostas[1];
        if (!itens.length) {
          this.$window.location.replace(ROTA_CARRINHO);
          return;
        }
        if (itens.some((item) => !item.disponivel)) {
          this.$window.location.replace(ROTA_CARRINHO + '?aviso=indisponivel');
          return;
        }
        this.cliente = cliente;
        this.dados = Object.assign({}, this.dados, { nome: cliente.nome || '', email: cliente.email || '' });
        if (cliente.telefone && this.dados.telefone === DDI) {
          this.dados.telefone = DDI + cliente.telefone;
        }
        this.definirItens(itens);
        this.definirRecebimentos(respostas[2]);
        this.revalidarCupom(this.carrinhoService.lerCupom());
        this.enderecosSalvos = respostas[3];
        this.carregando = false;
        const padrao = this.enderecosSalvos.find((e) => e.padrao);
        if (padrao) {
          this.escolherEnderecoSalvo(padrao.id);
          return;
        }
        this.usarCepDaCarrinho();
      }).catch((resposta) => {
        if (resposta && resposta.status === 401) {
          this.$window.location.replace(ROTA_ENTRAR);
          return;
        }
        this.carregando = false;
        this.avisar(this.api.mensagemErro(resposta), 'erro');
      });
    }

    // Desmonta o Brick do cartão ao sair da tela.
    $onDestroy() {
      this.desmontarCartao();
    }

    // Cartão: /checkout?pedido=N paga com outro cartão um pedido já criado (aguardando, com a cobrança anterior recusada).
    // Fora disso volta à página do pedido.
    iniciarPedido(id) {
      const paginaPedido = '/conta/pedido?id=' + encodeURIComponent(id);
      this.$q.all([
        this.clienteService.atual(),
        this.pedidoService.detalhe(id),
        this.pagamentoService.disponiveis().catch(() => [])
      ]).then((respostas) => {
        const pedido = respostas[1];
        const meio = respostas[2].find((r) => this.pagamentoService.isCartao(r));
        const cobranca = pedido.cobranca || null;
        if (!this.pedidoService.isCartao(pedido) || pedido.situacao !== PEDIDO_AGUARDANDO || !meio
          || (cobranca && !this.pedidoService.isCartaoRecusado(cobranca))) {
          this.$window.location.replace(paginaPedido);
          return;
        }
        this.cliente = respostas[0];
        this.dados = Object.assign({}, this.dados, { nome: this.cliente.nome || '', email: this.cliente.email || '' });
        this.recebimentos = [meio];
        this.recebimentoId = meio.id;
        this.recebimento = meio;
        this.pedidoCartao = pedido;
        this.cobrancaRecusada = cobranca;
        this.modoPedido = true;
        this.carregando = false;
        this.atualizarCartao();
      }).catch((resposta) => {
        if (resposta && resposta.status === 401) {
          this.$window.location.replace(ROTA_ENTRAR);
          return;
        }
        if (resposta && resposta.status === 404) {
          this.$window.location.replace('/conta/pedidos');
          return;
        }
        this.carregando = false;
        this.avisar(this.api.mensagemErro(resposta), 'erro');
      });
    }

    // Diz se o meio de pagamento escolhido é o cartão.
    isCartao() {
      return this.pagamentoService.isCartao(this.recebimento);
    }

    // Monta o Brick quando ele aparece (revisão com o cartão, ou o pagamento do pedido já criado) e desmonta quando some.
    atualizarCartao() {
      const mostrar = this.isCartao() && (this.modoPedido || this.etapa === ETAPAS.length);
      if (!mostrar) {
        this.desmontarCartao();
        return;
      }
      if (this.brick || this.montando) {
        return;
      }
      const montagem = ++this.montagem;
      const total = this.modoPedido ? this.pedidoCartao.total : this.total;
      this.montando = true;
      // Depois do digest: o elemento do Brick precisa estar na tela.
      this.$timeout(() => this.pagamentoService.montarCartao(ELEMENTO_CARTAO, {
        valor: total,
        parcelas: this.pagamentoService.parcelasPermitidas(total, this.recebimento),
        email: this.dados.email,
        aoEnviar: (dados) => this.pagarComCartao(dados),
        aoErro: (erro) => {
          if (erro && erro.type === 'critical') {
            this.$timeout(() => this.avisar(MENSAGEM_CARTAO_CARREGAR, 'erro'));
          }
        }
      })).then((brick) => {
        if (montagem !== this.montagem) {
          this.pagamentoService.desmontarCartao(brick);
          return;
        }
        this.brick = brick;
      }).catch(() => {
        if (montagem === this.montagem) {
          this.avisar(MENSAGEM_CARTAO_CARREGAR, 'erro');
        }
      }).finally(() => {
        if (montagem === this.montagem) {
          this.montando = false;
        }
      });
    }

    // Desmonta o Brick e descarta montagens em andamento.
    desmontarCartao() {
      this.montagem++;
      this.montando = false;
      this.pagamentoService.desmontarCartao(this.brick);
      this.brick = null;
    }

    // O token do Brick é de uso único: depois de cada envio o formulário é montado de novo.
    remontarCartao() {
      this.$timeout(() => {
        this.desmontarCartao();
        this.atualizarCartao();
      });
    }

    // onSubmit do Brick: cria o pedido com o token (ou, com o pedido já criado, tenta o novo cartão). A promessa devolvida
    // encerra o "processando" do Brick; o resultado vem pelo toast ou pela página do pedido.
    pagarComCartao(dadosCartao) {
      if (this.enviando) {
        return this.$q.reject();
      }
      if (this.modoPedido) {
        this.enviando = true;
        return this.pedidoService.pagarCartao(this.pedidoCartao.id, dadosCartao)
          .then((cobranca) => this.tratarCobranca(this.pedidoCartao, cobranca))
          .catch((resposta) => {
            this.enviando = false;
            this.avisar(resposta && resposta.status > 0 ? this.api.mensagemErro(resposta) : MENSAGEM_REDE, 'erro');
            this.remontarCartao();
          });
      }
      const erro = this.validarFinalizacao();
      if (erro) {
        this.avisar(erro, 'erro');
        this.remontarCartao();
        return this.$q.resolve();
      }
      const dados = this.montarPedido();
      dados.chave = this.chaveDaTentativa(dados);
      this.enviando = true;
      return this.pedidoService.criar(Object.assign({}, dados, dadosCartao))
        .then((pedido) => this.tratarCobranca(pedido, pedido.cobranca))
        .catch((resposta) => {
          this.enviando = false;
          this.tratarErro(resposta);
          this.remontarCartao();
        });
    }

    // Recusado: a tela passa a pagar o pedido criado com outro cartão; aprovado, em análise ou sem resposta: página do pedido.
    tratarCobranca(pedido, cobranca) {
      if (this.pedidoService.isCartaoRecusado(cobranca)) {
        this.enviando = false;
        this.pedidoCartao = pedido;
        this.cobrancaRecusada = cobranca;
        this.modoPedido = true;
        this.avisar(cobranca.mensagem || MENSAGEM_CARTAO_RECUSADO, 'erro');
        this.remontarCartao();
        return this.$q.resolve();
      }
      return this.irParaPedido(pedido);
    }

    // Continua "Finalizando…" até a página do pedido abrir; o endereço marcado para salvar é gravado antes.
    irParaPedido(pedido) {
      this.carrinhoService.esquecerCupom();
      return this.salvarEnderecoDoPedido().then((salvou) => {
        let destino = '/conta/pedido?id=' + encodeURIComponent(pedido.id) + '&criado=1';
        if (!salvou) {
          destino += '&endereco=nao-salvo';
        }
        this.$window.location.href = destino;
      });
    }

    // Guarda os itens do servidor e recalcula quantidade, subtotais e totais.
    definirItens(itens) {
      this.itens = itens;
      this.promocoes = itens.promocoes || this.promocoes;
      this.quantidade = this.carrinhoService.contar(itens);
      this.subtotal = this.carrinhoService.somar(itens, 'subtotal');
      this.subtotalNormal = this.carrinhoService.somar(itens, 'subtotalNormal');
      this.descontos = this.carrinhoService.somar(itens, 'economia');
      this.calcularTotal();
    }

    // Um meio só já vem escolhido; o escolhido que saiu da lista é desmarcado.
    definirRecebimentos(lista) {
      this.recebimentos = lista;
      let id = this.recebimentoId;
      if (!lista.some((r) => r.id === id)) {
        id = lista.length === 1 ? lista[0].id : null;
      }
      this.escolherRecebimento(id);
    }

    // Mesma ordem do servidor: promoção ou cupom (D27), cupom, desconto do meio sobre o subtotal já com o cupom e o frete.
    calcularTotal() {
      const percentual = this.recebimento && this.recebimento.desconto ? this.recebimento.desconto : 0;
      this.totais = this.carrinhoService.calcularTotais(this.subtotalNormal, this.subtotal, this.cupom, this.frete ? this.frete.valor : 0, percentual, this.promocoes);
      this.freteGratisPor = null;
      if (this.cupom && this.cupom.freteGratis) {
        this.freteGratisPor = 'cupom';
      } else if (this.promocoes.freteGratis && (!this.frete || this.frete.valor > 0)) {
        this.freteGratisPor = 'promoção';
      }
      this.descontoPagamento = this.totais.descontoPagamento;
      this.total = this.totais.total;
    }

    // Cupom (E52, bloco isolado): a prévia vem do servidor; o código vai no pedido, que confere tudo de novo.
    aplicarCupom() {
      const codigo = String(this.codigoCupom || '').trim().toUpperCase();
      if (!codigo) {
        this.avisar('Digite o código do cupom.', 'aviso');
        return;
      }
      this.aplicandoCupom = true;
      this.carrinhoService.validarCupom(codigo)
        .then((previa) => {
          this.definirCupom(previa);
          this.carrinhoService.guardarCupom(previa.codigo);
          this.codigoCupom = '';
          this.avisar('Cupom ' + previa.codigo + ' aplicado.', 'sucesso');
        })
        .catch((resposta) => this.avisar(this.api.mensagemErro(resposta), resposta && resposta.status === 422 ? 'aviso' : 'erro'))
        .finally(() => {
          this.aplicandoCupom = false;
        });
    }

    // Tira o cupom aplicado, inclusive do navegador.
    removerCupom() {
      this.carrinhoService.esquecerCupom();
      this.definirCupom(null);
    }

    // O cupom lembrado do carrinho é conferido ao abrir; recusado, sai com o motivo.
    revalidarCupom(codigo) {
      if (!codigo) {
        return;
      }
      this.carrinhoService.validarCupom(codigo)
        .then((previa) => this.definirCupom(previa))
        .catch((resposta) => {
          if (resposta && resposta.status === 422) {
            this.carrinhoService.esquecerCupom();
            this.avisar('Cupom ' + codigo + ' removido: ' + this.api.mensagemErro(resposta), 'aviso');
          }
        });
    }

    // O total muda: o Brick do cartão, se estiver na tela, é montado de novo com o valor certo.
    definirCupom(previa) {
      this.cupom = previa;
      this.calcularTotal();
      if (this.brick || this.montando) {
        this.remontarCartao();
      }
    }

    // O CEP calculado no carrinho (localStorage) já preenche o endereço e a cotação.
    usarCepDaCarrinho() {
      let cep = null;
      try {
        cep = this.$window.localStorage.getItem(CHAVE_CEP);
      } catch (erro) {
        cep = null;
      }
      if (!/^\d{8}$/.test(cep || '')) {
        return;
      }
      this.endereco = Object.assign({}, this.endereco, { cep: cep });
      this.buscarCep();
      this.calcularFrete();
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

    // Guarda os dados do comprador editados na etapa 1.
    alterarDados(dados) {
      this.dados = dados;
    }

    // Mensagem do aceite exigido; vazia se nem termos nem privacidade estão ativos (sem checkbox e sem exigência).
    mensagemAceite() {
      const termos = this.loja.paginas.indexOf('termos') > -1;
      const privacidade = this.loja.paginas.indexOf('privacidade') > -1;
      if (termos && privacidade) {
        return MENSAGENS_ACEITE.ambos;
      }
      if (termos) {
        return MENSAGENS_ACEITE.termos;
      }
      if (privacidade) {
        return MENSAGENS_ACEITE.privacidade;
      }
      return '';
    }

    // Guarda o aceite dos termos.
    alterarAceite(aceite) {
      this.aceite = aceite === true;
    }

    // Endereço salvo escolhido preenche os campos e cota o frete do CEP dele; null volta para "Outro endereço", em branco.
    escolherEnderecoSalvo(id) {
      const salvo = this.enderecosSalvos.find((e) => e.id === id);
      this.enderecoSalvoId = null;
      let endereco = { cep: null, logradouro: '', numero: '', complemento: '', bairro: '', cidade: '', uf: '' };
      if (salvo) {
        this.enderecoSalvoId = salvo.id;
        endereco = {
          cep: salvo.cep,
          logradouro: salvo.logradouro,
          numero: salvo.numero,
          complemento: salvo.complemento || '',
          bairro: salvo.bairro,
          cidade: salvo.cidade,
          uf: salvo.uf
        };
      }
      this.alterarEndereco(endereco);
      if (salvo && this.cepCotado !== salvo.cep) {
        this.calcularFrete();
      }
    }

    // Guarda a escolha de salvar o endereço.
    alterarSalvar(salvar) {
      this.salvarEndereco = salvar;
    }

    // CEP diferente do cotado invalida as opções de frete.
    alterarEndereco(endereco) {
      this.endereco = endereco;
      if (this.opcoes.length && endereco.cep !== this.cepCotado) {
        this.definirOpcoes([], null);
        this.recalcular = true;
      }
    }

    // Preenche o endereço pelo CEP (ViaCEP), se o CEP não mudou durante a espera.
    buscarCep() {
      const cep = this.endereco.cep;
      if (!cep || cep.length !== 8) {
        this.avisar('Informe um CEP válido, com 8 números.', 'erro');
        return;
      }
      this.buscando = true;
      this.freteService.buscarCep(cep)
        .then((achado) => {
          if (this.endereco.cep !== cep) {
            return;
          }
          this.endereco = Object.assign({}, this.endereco, {
            logradouro: achado.logradouro || this.endereco.logradouro,
            bairro: achado.bairro || this.endereco.bairro,
            cidade: achado.cidade || this.endereco.cidade,
            uf: achado.uf || this.endereco.uf
          });
        })
        .catch((resposta) => this.avisar(this.api.mensagemErro(resposta), 'erro'))
        .finally(() => {
          this.buscando = false;
        });
    }

    // Cota o frete do CEP, lembra o CEP no navegador e avisa se faltou opção.
    calcularFrete() {
      const cep = this.endereco.cep;
      if (this.cotando) {
        return;
      }
      if (!cep || cep.length !== 8) {
        this.avisar('Informe um CEP válido, com 8 números.', 'erro');
        return;
      }
      this.cotando = true;
      this.freteService.cotar(cep)
        .then((resultado) => {
          this.definirOpcoes(resultado.opcoes, cep);
          try {
            this.$window.localStorage.setItem(CHAVE_CEP, cep);
          } catch (erro) {
            // Sem localStorage o CEP só não fica lembrado.
          }
          if (resultado.aviso) {
            this.avisar(resultado.aviso + (this.opcoes.length ? ' A retirada na loja continua disponível.' : ''), 'erro');
          } else if (!this.opcoes.length) {
            this.avisar('Nenhuma opção de entrega para este CEP.', 'erro');
          }
        })
        .catch((resposta) => {
          this.definirOpcoes([], null);
          this.avisar(this.api.mensagemErro(resposta), 'erro');
        })
        .finally(() => {
          this.cotando = false;
        });
    }

    // Guarda as opções de frete do CEP cotado e limpa a escolha.
    definirOpcoes(opcoes, cep) {
      this.opcoes = opcoes;
      this.cepCotado = cep;
      this.recalcular = false;
      this.escolherFrete(null);
    }

    // Marca a opção de frete e refaz os totais.
    escolherFrete(codigo) {
      this.freteCodigo = codigo;
      this.frete = this.opcoes.find((opcao) => opcao.codigo === codigo) || null;
      this.calcularTotal();
    }

    // Marca o meio de pagamento e refaz os totais (o desconto depende do meio).
    escolherRecebimento(id) {
      this.recebimentoId = id;
      this.recebimento = this.recebimentos.find((r) => r.id === id) || null;
      this.calcularTotal();
    }

    // Etapas já passadas podem ser revistas; para frente só pelo Continuar (que valida).
    irPara(etapa) {
      if (etapa < this.etapa) {
        this.etapa = etapa;
        this.rolarParaTopo();
      }
      this.atualizarCartao();
    }

    // Volta uma etapa.
    voltar() {
      this.irPara(this.etapa - 1);
    }

    // Valida a etapa atual e avança.
    continuar() {
      const erro = this.validarEtapa(this.etapa);
      if (erro) {
        this.avisar(erro, 'erro');
        return;
      }
      this.etapa = Math.min(this.etapa + 1, ETAPAS.length);
      this.rolarParaTopo();
      this.atualizarCartao();
    }

    // Rola a página suavemente até o topo.
    rolarParaTopo() {
      this.$window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    // Confere o básico de cada etapa antes de avançar; o servidor valida tudo de novo.
    validarEtapa(etapa) {
      if (etapa === 1) {
        const dados = this.dados;
        const telefone = this.pedidoService.telefoneSemDdi(dados.telefone);
        if (!(dados.nome || '').trim()) {
          return 'Informe seu nome.';
        }
        if (!/^\d{10,11}$/.test(telefone) || String(dados.telefone || '').indexOf(DDI) !== 0) {
          return 'Informe o telefone com DDI 55 e DDD, ex.: +55 (47) 99999-9999.';
        }
        if (!dados.cpf || dados.cpf.length !== 11) {
          return 'Informe o CPF com 11 números.';
        }
      }
      if (etapa === 2) {
        if (!this.frete) {
          return this.opcoes.length ? 'Escolha a forma de entrega.' : 'Calcule o frete para escolher a entrega.';
        }
        if (!this.frete.retirada) {
          const e = this.endereco;
          if (e.cep !== this.cepCotado) {
            return 'O CEP mudou. Calcule o frete de novo.';
          }
          if (!(e.logradouro || '').trim() || !(e.numero || '').trim() || !(e.bairro || '').trim() || !(e.cidade || '').trim() || !e.uf) {
            return 'Preencha o endereço de entrega: rua, número, bairro, cidade e UF.';
          }
        }
      }
      if (etapa === 3) {
        if (!this.recebimentos.length) {
          return MENSAGEM_SEM_PAGAMENTO;
        }
        if (!this.recebimento) {
          return 'Escolha a forma de pagamento.';
        }
      }
      return null;
    }

    // Monta o corpo do POST de criação do pedido (endereço só fora da retirada).
    montarPedido() {
      const dados = {
        nome: this.dados.nome,
        email: this.dados.email,
        telefone: this.pedidoService.telefoneSemDdi(this.dados.telefone),
        cpf: this.dados.cpf,
        recebimento: this.recebimentoId,
        frete: this.freteCodigo,
        aceite: this.aceite ? 1 : 0,
        cupom: this.cupom ? this.cupom.codigo : null
      };
      if (this.frete && !this.frete.retirada) {
        ['cep', 'logradouro', 'numero', 'complemento', 'bairro', 'cidade', 'uf'].forEach((campo) => {
          dados[campo] = this.endereco[campo] || null;
        });
      }
      return dados;
    }

    // A mesma tentativa (mesmo carrinho e mesmos dados) reaproveita a chave: repetir o envio devolve o mesmo pedido.
    chaveDaTentativa(dados) {
      const assinatura = JSON.stringify([dados, this.itens.map((item) => [item.idVariacao, item.quantidade, item.preco])]);
      if (!this.chave || assinatura !== this.assinaturaChave) {
        this.chave = this.pedidoService.gerarChave();
        this.assinaturaChave = assinatura;
      }
      return this.chave;
    }

    // Confere tudo antes de enviar (e-mail confirmado, cada etapa e o aceite); com erro numa etapa, volta para ela.
    validarFinalizacao() {
      if (!this.cliente || !this.cliente.verificado) {
        return 'Confirme seu e-mail para finalizar a compra.';
      }
      for (let etapa = 1; etapa < ETAPAS.length; etapa++) {
        const erro = this.validarEtapa(etapa);
        if (erro) {
          this.etapa = etapa;
          this.atualizarCartao();
          return erro;
        }
      }
      const mensagemAceite = this.mensagemAceite();
      if (mensagemAceite && !this.aceite) {
        return mensagemAceite;
      }
      return null;
    }

    // Valida tudo, aplica a chave da tentativa e cria o pedido; no cartão, quem envia é o Brick.
    finalizar() {
      if (this.enviando) {
        return;
      }
      const erro = this.validarFinalizacao();
      if (erro) {
        this.avisar(erro, 'erro');
        return;
      }
      const dados = this.montarPedido();
      dados.chave = this.chaveDaTentativa(dados);
      this.enviando = true;
      this.pedidoService.criar(dados)
        .then((pedido) => this.irParaPedido(pedido))
        .catch((resposta) => {
          this.enviando = false;
          this.tratarErro(resposta);
        });
    }

    // Com "Salvar este endereço" marcado (outro endereço, fora da retirada), grava no cadastro depois do pedido feito.
    // Devolve true se não havia o que salvar ou se salvou; a falha não desfaz o pedido: a próxima tela avisa pelo toast.
    salvarEnderecoDoPedido() {
      if (!this.loja.temFuncionalidade('enderecos') || this.enderecoSalvoId || !this.salvarEndereco.marcar || !this.frete || this.frete.retirada || this.enderecosSalvos.length >= LIMITE_ENDERECOS) {
        return this.$q.resolve(true);
      }
      const e = this.endereco;
      return this.clienteService.salvarEndereco({
        apelido: (this.salvarEndereco.apelido || '').trim() || null,
        cep: e.cep,
        logradouro: e.logradouro,
        numero: e.numero,
        complemento: e.complemento || null,
        bairro: e.bairro,
        cidade: e.cidade,
        uf: e.uf,
        padrao: false
      }).then(() => true).catch(() => false);
    }

    // 422 leva à etapa do primeiro campo com erro; item sem estoque ou carrinho vazio voltam ao carrinho.
    tratarErro(resposta) {
      const status = resposta ? resposta.status : 0;
      if (status === 401) {
        this.$window.location.href = ROTA_ENTRAR;
        return;
      }
      if (status <= 0) {
        this.avisar(MENSAGEM_REDE, 'erro');
        return;
      }
      const erro = resposta.data && resposta.data.error;
      const campos = erro && erro.details ? Object.keys(erro.details) : [];
      if (campos.some((campo) => campo === 'carrinho' || campo.indexOf('item-') === 0)) {
        this.$window.location.href = ROTA_CARRINHO + '?aviso=indisponivel';
        return;
      }
      if (campos.indexOf('chave') > -1) {
        this.chave = null;
      }
      if (campos.indexOf('frete') > -1) {
        this.definirOpcoes([], null);
        this.recalcular = true;
      }
      if (campos.indexOf('cupom') > -1) {
        this.removerCupom();
      }
      if (campos.indexOf('recebimento') > -1) {
        this.pagamentoService.disponiveis().then((lista) => this.definirRecebimentos(lista)).catch(angular.noop);
      }
      const etapas = campos.map((campo) => ETAPA_DO_CAMPO[campo]).filter((etapa) => etapa);
      if (etapas.length) {
        this.etapa = Math.min.apply(null, etapas);
        this.rolarParaTopo();
        this.atualizarCartao();
      }
      this.avisar(this.api.mensagemErro(resposta), 'erro');
    }

  }

  angular
    .module('luci.checkout')
    .controller('CheckoutController', CheckoutController);
})();
