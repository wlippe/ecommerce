(() => {
  'use strict';

  // <app-atendimento id-chamado="N ou vazio" abrir-novo="true?" pedido-novo="N?" on-aviso="fn(texto, tipo)" on-confirmar="fn(dados)">: tela
  // /conta/atendimento (E58). Sem id-chamado lista os chamados do cliente e o "Adicionar" abre o <app-modal-chamado>; com id mostra o
  // detalhe e a conversa (texto puro, só interpolado), o campo de resposta e "Encerrar chamado" (a confirmação é do container).
  // Carrega o próprio estado e avisa pelo toast do container. Chamado de outro cliente ou inexistente: "Não encontramos este chamado.".
  const DIAS_REABRIR = 7;
  const CLASSES = { 1: 'orange', 2: 'ok', 3: 'out' };

  angular
    .module('luci.atendimento', ['luci.core', 'luci.status', 'luci.modal-chamado'])
    .component('appAtendimento', {
      templateUrl: '/public/components/atendimento/atendimento.html',
      bindings: {
        idChamado: '@',
        abrirNovo: '<',
        pedidoNovo: '@',
        onAviso: '&',
        onConfirmar: '&'
      },
      controller: 'AtendimentoController'
    });

  class AtendimentoController {

    // Serviços injetados no controller.
    static get $inject() {
      return ['$q', '$window', 'ApiService', 'ClienteService', 'PedidoService'];
    }

    // Começa carregando, sem chamados nem pedidos.
    constructor($q, $window, ApiService, ClienteService, PedidoService) {
      this.$q = $q;
      this.$window = $window;
      this.api = ApiService;
      this.clienteService = ClienteService;
      this.pedidoService = PedidoService;
      this.carregando = true;
      this.chamados = [];
      this.chamado = null;
      this.pedidos = [];
      this.modalAberto = false;
      this.idPedidoInicial = null;
      this.resposta = '';
      this.enviando = false;
      this.tamanhoResposta = 2000;
    }

    // Lista os chamados do cliente ou, com id na URL, carrega o detalhe; abre o modal se pedido.
    $onInit() {
      const id = /^\d+$/.test(this.idChamado || '') ? this.idChamado : null;
      const pedidos = this.pedidoService.listar().then((lista) => {
        this.pedidos = lista || [];
      }).catch(angular.noop);

      if (id) {
        this.clienteService.detalharChamado(id)
          .then((chamado) => {
            this.chamado = this.montar(chamado);
          })
          .catch((resposta) => {
            if (!resposta || resposta.status !== 404) {
              this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
            }
          })
          .finally(() => {
            this.carregando = false;
          });
        return;
      }

      this.clienteService.listarChamados()
        .then((lista) => {
          this.chamados = lista.map((chamado) => this.montar(chamado));
        })
        .catch((resposta) => this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' }))
        .finally(() => {
          this.carregando = false;
        });
      if (this.abrirNovo) {
        pedidos.then(() => {
          this.idPedidoInicial = /^\d+$/.test(this.pedidoNovo || '') ? Number(this.pedidoNovo) : null;
          this.modalAberto = true;
        });
      }
    }

    // Acrescenta o que a tela mostra: classe do selo, datas e, no detalhe, o autor e a data das mensagens.
    montar(chamado) {
      const formatar = (texto, comAno) => this.pedidoService.formatarData(texto, comAno);
      const prazo = formatar(chamado.prazoEm, false).split(' ')[0];
      const montado = Object.assign({}, chamado, {
        classe: CLASSES[chamado.situacao] || 'out',
        prazo: prazo,
        atividade: formatar(chamado.ultimaAtividade, true),
        criado: formatar(chamado.criadoEm, true),
        aguardando: chamado.situacao === 1,
        encerrado: chamado.situacao === 3,
        reabrivel: this.isReabrivel(chamado)
      });
      if (chamado.mensagens) {
        montado.mensagens = chamado.mensagens.map((mensagem) => Object.assign({
          autorExibido: mensagem.loja ? 'Loja' : 'Você',
          data: formatar(mensagem.criadoEm, true)
        }, mensagem));
      }
      return montado;
    }

    // Encerrado há mais de 7 dias não reabre (o servidor confere de novo).
    isReabrivel(chamado) {
      if (chamado.situacao !== 3) {
        return true;
      }
      const encerrado = Date.parse(String(chamado.encerradoEm || '').replace(' ', 'T'));
      return isNaN(encerrado) || Date.now() - encerrado <= DIAS_REABRIR * 86400000;
    }

    // Abre o modal de novo chamado, sem pedido pré-selecionado.
    abrirModal() {
      this.idPedidoInicial = null;
      this.modalAberto = true;
    }

    // Fecha o modal de novo chamado.
    fecharModal() {
      this.modalAberto = false;
    }

    // Devolve a promessa para o modal mostrar "Enviando…"; no erro o modal continua aberto e o toast avisa.
    abrir(dados) {
      return this.clienteService.abrirChamado(dados)
        .then((chamado) => {
          const montado = this.montar(chamado);
          this.chamado = montado;
          this.modalAberto = false;
          this.$window.history.replaceState(null, '', '/conta/atendimento?id=' + montado.id);
          this.$window.document.title = 'Chamado ' + montado.protocolo;
          this.onAviso({ texto: 'Chamado aberto. Protocolo ' + montado.protocolo + '. Responderemos até ' + montado.prazo + '.', tipo: 'sucesso' });
        })
        .catch((resposta) => {
          this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: resposta && resposta.status === 422 ? 'aviso' : 'erro' });
          return this.$q.reject(resposta);
        });
    }

    // Envia a resposta do cliente ao chamado aberto; texto vazio só avisa.
    enviar() {
      const texto = (this.resposta || '').trim();
      if (this.enviando) {
        return;
      }
      if (!texto) {
        this.onAviso({ texto: 'Escreva a sua mensagem.', tipo: 'aviso' });
        return;
      }
      this.enviando = true;
      this.clienteService.responderChamado(this.chamado.id, texto)
        .then((chamado) => {
          this.chamado = this.montar(chamado);
          this.resposta = '';
          this.onAviso({ texto: 'Mensagem enviada. Responderemos até ' + this.chamado.prazo + '.', tipo: 'sucesso' });
        })
        .catch((resposta) => this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: resposta && resposta.status === 422 ? 'aviso' : 'erro' }))
        .finally(() => {
          this.enviando = false;
        });
    }

    // Pede a confirmação ao container; no sucesso relê o chamado.
    encerrar() {
      const chamado = this.chamado;
      this.onConfirmar({
        dados: {
          titulo: 'Encerrar chamado',
          mensagem: 'Encerrar o chamado ' + chamado.protocolo + '?',
          detalhe: 'Você poderá escrever de novo em até 7 dias; depois, será preciso abrir outro chamado.',
          botao: 'Encerrar',
          icone: 'bi-check2-circle',
          perigo: false,
          processando: 'Encerrando…',
          executar: () => this.clienteService.encerrarChamado(chamado.id)
            .then(() => this.clienteService.detalharChamado(chamado.id))
            .then((atualizado) => {
              this.chamado = this.montar(atualizado);
              this.onAviso({ texto: 'Chamado encerrado.', tipo: 'sucesso' });
            })
        }
      });
    }

  }

  angular
    .module('luci.atendimento')
    .controller('AtendimentoController', AtendimentoController);
})();
