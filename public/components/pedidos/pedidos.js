(() => {
  'use strict';

  // <app-pedidos>: telas /conta (área da conta), /conta/pedidos (lista) e /conta/pedido?id=N (detalhe) do cliente logado. O caminho escolhe a tela;
  // ?criado=1 (vindo do checkout) vira o toast de sucesso. Copia a chave PIX que o detalhe pede e avisa pelo toast. Guarda a confirmação de exclusão (endereços) e o modal
  // do arrependimento ("Desistir da compra"): confirmado, registra a desistência e mostra o recibo com o protocolo.
  // PIX automático aguardando: consulta a cobrança no banco da loja a cada 5 s (QR Code e copia e cola) e para quando o pedido
  // sai do aguardando, a cobrança se encerra ou a tela fecha; "Gerar PIX novamente" repete a criação com a mesma idempotência.
  // Cartão (E25): a cobrança vem no detalhe; em análise (ou sem resposta do provedor) consulta do mesmo jeito; recusada não consulta.
  // /conta/favoritos (E51): o <app-favoritos> carrega a própria lista (favoritos e avisos de reposição) e avisa pelo toast daqui.
  // /conta/atendimento (E58): o <app-atendimento> carrega a lista ou, com ?id=N, o chamado; ?novo=1&pedido=N abre o modal de novo chamado.
  // A confirmação de "Encerrar chamado" vem dele e passa pelo <app-modal-confirm> daqui.
  // Rastreio (E29): com etiqueta do Melhor Envio rastreável, confere o rastreio uma vez ao abrir (a loja limita a frequência) e troca o pedido.
  const SEGUNDOS_PIX = 5;
  const COBRANCAS_ENCERRADAS = [3, 4, 5];
  const PAGINAS = { '/conta': 'conta', '/conta/pedidos': 'lista', '/conta/pedido': 'detalhe', '/conta/favoritos': 'favoritos', '/conta/atendimento': 'atendimento' };

  angular
    .module('luci.pedidos', ['luci.core', 'luci.navbar', 'luci.footer', 'luci.toast', 'luci.pedido-lista', 'luci.pedido-detalhe', 'luci.modal-arrependimento', 'luci.modal-avaliacao', 'luci.modal-confirm', 'luci.minha-conta', 'luci.qr-codigo', 'luci.favoritos', 'luci.atendimento'])
    .component('appPedidos', {
      templateUrl: '/public/components/pedidos/pedidos.html',
      controller: 'PedidosController'
    });

  class PedidosController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$q', '$window', '$interval', 'ApiService', 'CarrinhoService', 'ClienteService', 'PedidoService', 'AvaliacaoService', 'LOJA'];
    }

    // Guarda os serviços e o estado inicial da tela.
    constructor($q, $window, $interval, ApiService, CarrinhoService, ClienteService, PedidoService, AvaliacaoService, LOJA) {
      this.$q = $q;
      this.$interval = $interval;
      this.$window = $window;
      this.api = ApiService;
      this.carrinhoService = CarrinhoService;
      this.clienteService = ClienteService;
      this.pedidoService = PedidoService;
      this.loja = LOJA;
      this.carregando = true;
      this.pagina = 'lista';
      this.idChamado = '';
      this.abrirNovoChamado = false;
      this.pedidoNovo = '';
      this.pedidos = [];
      this.pedido = null;
      this.cliente = null;
      this.quantidadeCarrinho = 0;
      this.notificacao = null;
      this.modalArrependimento = false;
      // E54: avaliação do item (modal de nota, comentário e fotos).
      this.avaliacaoService = AvaliacaoService;
      this.modalAvaliacao = false;
      this.itemAvaliacao = null;
      // Pedido de confirmação aberto no <app-modal-confirm>: {titulo, mensagem, detalhe, executar()}.
      this.confirmacao = null;
      this.confirmarAberto = false;
      // PIX automático: a cobrança lida do servidor, o relógio da consulta e o "Gerar PIX novamente" em andamento.
      this.pagamento = null;
      this.relogioPix = null;
      this.consultandoPix = false;
      this.gerandoPix = false;
    }

    // Para a consulta do PIX ao sair da tela.
    $onDestroy() {
      this.pararPix();
    }

    // Escolhe a tela pelo endereço (conta, lista, atendimento, favoritos ou detalhe) e carrega os dados.
    $onInit() {
      const local = this.$window.location;
      const parametros = new URLSearchParams(local.search);
      this.pagina = PAGINAS[local.pathname] || 'lista';

      this.carrinhoService.listar().then((itens) => {
        this.quantidadeCarrinho = this.carrinhoService.contar(itens);
      }).catch(angular.noop);

      if (this.pagina === 'conta') {
        this.$window.document.title = 'Minha conta · ' + this.loja.nome;
        this.$q.all([this.clienteService.atual(), this.pedidoService.listar()])
          .then((respostas) => {
            this.cliente = respostas[0];
            this.pedidos = respostas[1];
          })
          .catch((resposta) => this.avisar(this.api.mensagemErro(resposta), 'erro'))
          .finally(() => {
            this.carregando = false;
          });
        return;
      }

      if (this.pagina === 'favoritos') {
        this.$window.document.title = 'Favoritos · ' + this.loja.nome;
        this.carregando = false;
        return;
      }

      if (this.pagina === 'atendimento') {
        this.$window.document.title = 'Atendimento · ' + this.loja.nome;
        this.idChamado = parametros.get('id') || '';
        this.abrirNovoChamado = parametros.get('novo') === '1';
        this.pedidoNovo = parametros.get('pedido') || '';
        this.carregando = false;
        return;
      }

      if (this.pagina === 'lista') {
        this.$window.document.title = 'Meus pedidos · ' + this.loja.nome;
        this.pedidoService.listar()
          .then((pedidos) => {
            this.pedidos = pedidos;
          })
          .catch((resposta) => this.avisar(this.api.mensagemErro(resposta), 'erro'))
          .finally(() => {
            this.carregando = false;
          });
        return;
      }

      const id = parametros.get('id') || '';
      if (parametros.get('criado') === '1') {
        if (parametros.get('endereco') === 'nao-salvo') {
          this.avisar('Pedido realizado! Não foi possível salvar o endereço; você pode adicioná-lo em Minha conta.', 'aviso');
        } else {
          this.avisar('Pedido realizado!', 'sucesso');
        }
      }
      this.$window.document.title = 'Pedido #' + id + ' · ' + this.loja.nome;
      if (!/^\d+$/.test(id)) {
        this.carregando = false;
        return;
      }
      this.pedidoService.detalhe(id)
        .then((pedido) => {
          this.pedido = pedido;
          this.iniciarPix();
          this.consultarRastreio(pedido);
        })
        .catch((resposta) => {
          if (!resposta || resposta.status !== 404) {
            this.avisar(this.api.mensagemErro(resposta), 'erro');
          }
        })
        .finally(() => {
          this.carregando = false;
        });
    }

    // Falha da consulta não aparece para o cliente: o pedido já carregado continua na tela.
    consultarRastreio(pedido) {
      if (!pedido.entrega || !pedido.entrega.consultavel) {
        return;
      }
      this.pedidoService.rastreio(pedido.id).then((atualizado) => {
        if (atualizado && this.pedido && atualizado.id === this.pedido.id) {
          this.pedido = atualizado;
        }
      }).catch(angular.noop);
    }

    // tipo: 'sucesso' ou 'erro' (cor do toast).
    avisar(texto, tipo) {
      this.notificacao = { tipo: tipo || 'erro', texto: texto };
    }

    // Objeto novo (o filho só reage a troca de referência).
    atualizarCliente(cliente) {
      this.cliente = cliente;
    }

    // Abre o modal de confirmação com os dados recebidos.
    abrirConfirmacao(dados) {
      this.confirmacao = dados;
      this.confirmarAberto = true;
    }

    // No sucesso fecha o modal; no erro o toast avisa e o modal continua aberto.
    confirmar() {
      if (!this.confirmacao) {
        return null;
      }
      return this.confirmacao.executar()
        .then(() => {
          this.confirmarAberto = false;
        })
        .catch((resposta) => {
          this.avisar(this.api.mensagemErro(resposta), 'erro');
          throw resposta;
        });
    }

    // Fecha o modal de confirmação e esquece a ação.
    fecharConfirmacao() {
      this.confirmarAberto = false;
      this.confirmacao = null;
    }

    // Abre o modal de arrependimento.
    abrirArrependimento() {
      this.modalArrependimento = true;
    }

    // Fecha o modal de arrependimento.
    fecharArrependimento() {
      this.modalArrependimento = false;
    }

    // Desistência simples do arrependimento (sem a solicitação por item, quando "trocas" está desligada): confirma e mostra o recibo.
    desistir() {
      const pedido = this.pedido;
      this.abrirConfirmacao({
        titulo: 'Desistir da compra?',
        mensagem: 'Você vai registrar a desistência do pedido nº ' + pedido.id + ' e receber um protocolo por e-mail.',
        detalhe: 'Direito de arrependimento (CDC, art. 49).',
        perigo: false,
        botao: 'Desistir da compra',
        processando: 'Enviando…',
        icone: 'bi-arrow-return-left',
        executar: () => this.pedidoService.arrepender(pedido.id).then((atualizado) => {
          this.pedido = atualizado;
          this.avisar('Desistência registrada. Protocolo ' + atualizado.devolucao.protocolo + '.', 'sucesso');
        })
      });
    }

    // Devolve a promessa para o modal mostrar "Enviando…"; no erro o modal continua aberto e o toast avisa. Com aviso (sem dados),
    // o modal só pede o toast de orientação.
    solicitar(dados, fotos, aviso) {
      if (dados === null) {
        this.avisar(aviso, 'aviso');
        return this.$q.resolve();
      }
      return this.pedidoService.solicitar(this.pedido.id, dados, fotos)
        .then((pedido) => {
          this.pedido = pedido;
          this.modalArrependimento = false;
          this.avisar('Solicitação registrada. Protocolo ' + pedido.devolucao.protocolo + '.', 'sucesso');
        })
        .catch((resposta) => {
          this.avisar(this.api.mensagemErro(resposta), 'erro');
          return this.$q.reject(resposta);
        });
    }

    // ---- Avaliação do item (E54): cria ou corrige; depois o detalhe do pedido é relido para mostrar a situação nova ----
    abrirAvaliacao(item) {
      this.itemAvaliacao = item;
      this.modalAvaliacao = true;
    }

    // Fecha o modal de avaliação.
    fecharAvaliacao() {
      this.modalAvaliacao = false;
    }

    // Devolve a promessa para o modal mostrar "Enviando…"; no erro o modal continua aberto e o toast avisa. Com aviso (sem dados),
    // o modal só pede o toast de orientação.
    salvarAvaliacao(dados, fotos, aviso) {
      if (dados === null) {
        this.avisar(aviso, 'aviso');
        return this.$q.resolve();
      }
      return this.avaliacaoService.salvar(dados, fotos)
        .then(() => {
          this.modalAvaliacao = false;
          this.avisar('Avaliação enviada. Ela aparece na loja depois de aprovada.', 'sucesso');
          return this.pedidoService.detalhe(this.pedido.id)
            .then((pedido) => {
              this.pedido = pedido;
            })
            .catch(angular.noop);
        })
        .catch((resposta) => {
          this.avisar(this.api.mensagemErro(resposta), resposta && resposta.status === 422 ? 'aviso' : 'erro');
          return this.$q.reject(resposta);
        });
    }

    // Só o PIX automático aguardando consulta a cobrança; os outros param o relógio.
    iniciarPix() {
      const cartao = this.pedidoService.isCartao(this.pedido);
      if (cartao) {
        this.pagamento = this.pedido.cobranca || null;
      }
      if ((!this.pedidoService.isPixAutomatico(this.pedido) && !cartao) || this.pedido.situacao !== this.pedidoService.SITUACAO_AGUARDANDO
        || (cartao && (!this.pagamento || this.pedidoService.isCartaoRecusado(this.pagamento)))) {
        this.pararPix();
        return;
      }
      this.consultarPix();
      if (!this.relogioPix) {
        this.relogioPix = this.$interval(() => this.consultarPix(), SEGUNDOS_PIX * 1000);
      }
    }

    // Cancela a consulta periódica do PIX.
    pararPix() {
      if (this.relogioPix) {
        this.$interval.cancel(this.relogioPix);
        this.relogioPix = null;
      }
    }

    // Falha passageira (rede) só espera a próxima consulta; 404 (sem cobrança) para o relógio.
    consultarPix() {
      if (this.consultandoPix || !this.pedido) {
        return;
      }
      this.consultandoPix = true;
      this.pedidoService.pagamento(this.pedido.id)
        .then((pagamento) => {
          this.pagamento = pagamento;
          if (pagamento.pedidoSituacao !== this.pedidoService.SITUACAO_AGUARDANDO || COBRANCAS_ENCERRADAS.includes(pagamento.situacao)) {
            this.pararPix();
            this.recarregarPedido(pagamento.pedidoSituacao);
          }
          if (this.pedidoService.isCartaoRecusado(pagamento) && pagamento.pedidoSituacao === this.pedidoService.SITUACAO_AGUARDANDO) {
            this.avisar(pagamento.mensagem, 'erro');
          }
        })
        .catch((resposta) => {
          if (resposta && resposta.status === 404) {
            this.pararPix();
          }
        })
        .finally(() => {
          this.consultandoPix = false;
        });
    }

    // O pedido saiu do aguardando (pago, expirado ou cancelado): relê o detalhe e avisa.
    recarregarPedido(situacao) {
      this.pedidoService.detalhe(this.pedido.id)
        .then((pedido) => {
          this.pedido = pedido;
          if (situacao === 2) {
            this.avisar('Pagamento confirmado!', 'sucesso');
          } else if (situacao === 4) {
            this.avisar('O prazo para pagar este pedido terminou.', 'aviso');
          }
        })
        .catch((resposta) => this.avisar(this.api.mensagemErro(resposta), 'erro'));
    }

    // Pede um novo PIX para o pedido e atualiza a cobrança.
    gerarPix() {
      if (this.gerandoPix || !this.pedido) {
        return;
      }
      this.gerandoPix = true;
      this.pedidoService.gerarPix(this.pedido.id)
        .then((pagamento) => {
          this.pagamento = pagamento;
          this.avisar('PIX gerado. Pague pelo QR Code ou pelo código copia e cola.', 'sucesso');
        })
        .catch((resposta) => {
          this.avisar(this.api.mensagemErro(resposta), 'erro');
          this.consultarPix();
        })
        .finally(() => {
          this.gerandoPix = false;
        });
    }

    // Copia o código PIX (copia e cola) e avisa o resultado.
    copiarCodigo(texto) {
      this.pedidoService.copiar(texto)
        .then(() => this.avisar('Código PIX copiado.', 'sucesso'))
        .catch(() => this.avisar('Não foi possível copiar. Selecione o código e copie manualmente.', 'erro'));
    }

    // Copia a chave PIX e avisa o resultado.
    copiar(texto) {
      this.pedidoService.copiar(texto)
        .then(() => this.avisar('Chave PIX copiada.', 'sucesso'))
        .catch(() => this.avisar('Não foi possível copiar. Selecione a chave e copie manualmente.', 'erro'));
    }

  }

  angular
    .module('luci.pedidos')
    .controller('PedidosController', PedidosController);
})();
