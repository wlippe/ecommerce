(() => {
  'use strict';

  // <app-secao-atendimento ativa="secao === 'atendimento'" abrir="{id}" on-abrir-pedido="fn(id)" on-aviso="fn(texto, tipo)" on-confirmar="fn(confirmacao)">:
  // fila de atendimento do painel (E58; funcionalidade isolada). Seção com estado e carga próprios (convenção das seções novas): lista
  // paginada, buscada (protocolo, assunto, nome ou e-mail do cliente), filtrada por situação e por "só vencidos" e ordenada no servidor;
  // recarrega ao abrir. O olho abre o <app-modal-chamado-painel> (conversa, resposta da loja, encerrar); o olho do pedido fecha o modal e
  // pede ao container para abrir o pedido; `abrir` (objeto novo a cada pedido) abre direto um chamado (alerta da Visão geral).
  // "Encerrar" passa pelo <app-modal-confirm> do container. O toast é do container.
  const COLUNAS = [
    { campo: 'protocolo', rotulo: 'Protocolo' },
    { campo: 'assunto', rotulo: 'Assunto' },
    { campo: 'cliente', rotulo: 'Cliente' },
    { campo: 'situacao', rotulo: 'Situação' },
    { campo: 'prazo', rotulo: 'Prazo' }
  ];

  const FILTROS = [
    { valor: '', rotulo: 'Todas as situações' },
    { valor: '1', rotulo: 'Aguardando a loja' },
    { valor: '2', rotulo: 'Respondido' },
    { valor: '3', rotulo: 'Encerrado' }
  ];

  const ATRASO_BUSCA = 400;

  angular
    .module('luci.secao-atendimento', ['luci.core', 'luci.status', 'luci.modal-chamado-painel'])
    .component('appSecaoAtendimento', {
      templateUrl: '/public/components/secao-atendimento/secao-atendimento.html',
      bindings: {
        ativa: '<',
        abrir: '<',
        onAbrirPedido: '&',
        onAviso: '&',
        onConfirmar: '&'
      },
      controller: 'SecaoAtendimentoController'
    });

  class SecaoAtendimentoController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$q', 'ApiService', 'ClienteService', 'EstoqueService', 'PedidoService', 'PAINEL_CONFIG'];
    }

    // Guarda as dependências e inicia o estado da tela.
    constructor($q, ApiService, ClienteService, EstoqueService, PedidoService, PAINEL_CONFIG) {
      this.$q = $q;
      this.api = ApiService;
      this.clienteService = ClienteService;
      this.estoqueService = EstoqueService;
      this.pedidoService = PedidoService;
      this.porPagina = PAINEL_CONFIG.porPagina;
      this.colunas = COLUNAS;
      this.filtros = FILTROS;
      this.atrasoBusca = ATRASO_BUSCA;
      this.situacao = '';
      this.somenteVencidos = false;
      this.filtro = { termo: '' };
      this.ordem = null;
      this.pagina = 1;
      this.totalPaginas = 1;
      this.linhas = [];
      this.carregando = false;
      this.requisicao = 0;
      this.modalAberto = false;
      this.chamado = null;
      this.carregandoDetalhe = false;
      this.requisicaoDetalhe = 0;
      this.processando = false;
    }

    // Recarrega ao abrir a seção e abre o chamado pedido pelo alerta da Visão geral.
    $onChanges(mudancas) {
      if (mudancas.ativa && this.ativa) {
        this.carregar();
      }
      if (mudancas.abrir && this.abrir) {
        this.ver(this.abrir);
      }
    }

    // Aplica a busca da tabela e volta para a página 1.
    filtrar(filtro) {
      this.filtro = filtro;
      this.pagina = 1;
      this.carregar();
    }

    // Aplica a mudança de um filtro e volta para a página 1.
    mudarFiltro() {
      this.pagina = 1;
      this.carregar();
    }

    // Alterna a ordem da coluna (crescente ou decrescente) e volta para a página 1.
    ordenarPor(campo) {
      this.ordem = this.estoqueService.alternarOrdem(this.ordem, campo);
      this.pagina = 1;
      this.carregar();
    }

    // Vai para a página pedida da lista.
    irParaPagina(pagina) {
      this.pagina = pagina;
      this.carregar();
    }

    // Ícone do cabeçalho conforme a ordem atual da coluna.
    iconeOrdem(campo) {
      return this.estoqueService.iconeOrdem(this.ordem, campo);
    }

    // Valor de aria-sort do cabeçalho conforme a ordem atual da coluna.
    ariaOrdem(campo) {
      return this.estoqueService.ariaOrdem(this.ordem, campo);
    }

    // Só a última consulta vale: a resposta de uma consulta antiga que chega depois é descartada. Se a página pedida passou
    // do fim, pede a última.
    carregar() {
      const numero = ++this.requisicao;
      this.carregando = true;
      return this.clienteService.listarChamadosPainel({
        situacao: this.situacao,
        vencido: this.somenteVencidos ? 1 : null,
        pagina: this.pagina,
        por_pagina: this.porPagina,
        busca: this.filtro.termo,
        ordem: this.ordem ? this.ordem.campo : null,
        direcao: this.ordem ? (this.ordem.crescente ? 'asc' : 'desc') : null
      }).then((resultado) => {
        if (numero !== this.requisicao) {
          return null;
        }
        const totalPaginas = Math.max(1, Math.ceil(resultado.meta.total / (resultado.meta.porPagina || this.porPagina)));
        if (this.pagina > totalPaginas) {
          this.pagina = totalPaginas;
          return this.carregar();
        }
        this.linhas = resultado.itens.map((c) => this.montarLinha(c));
        this.totalPaginas = totalPaginas;
        this.carregando = false;
        return null;
      }).catch((resposta) => {
        if (numero !== this.requisicao) {
          return;
        }
        this.carregando = false;
        this.avisarErro(resposta);
      });
    }

    // Linha da lista: o chamado com classe, prazo e datas das mensagens já formatados.
    montarLinha(chamado) {
      return Object.assign({}, chamado, {
        classe: this.clienteService.classeChamado(chamado.situacao),
        classePrazo: this.clienteService.classePrazo(chamado),
        textoPrazo: this.clienteService.textoPrazo(chamado),
        prazo: this.pedidoService.formatarData(chamado.prazoEm, true),
        mensagens: (chamado.mensagens || []).map((m) => Object.assign({}, m, {
          data: this.pedidoService.formatarData(m.criadoEm, true)
        }))
      });
    }

    // Abre o modal e busca o detalhe; se o modal for fechado antes da resposta, ela é descartada.
    ver(linha) {
      const numero = ++this.requisicaoDetalhe;
      this.chamado = null;
      this.carregandoDetalhe = true;
      this.modalAberto = true;
      this.clienteService.detalharChamadoPainel(linha.id)
        .then((chamado) => {
          if (numero === this.requisicaoDetalhe) {
            this.chamado = this.montarLinha(chamado);
            this.carregandoDetalhe = false;
          }
        })
        .catch((resposta) => {
          if (numero !== this.requisicaoDetalhe) {
            return;
          }
          this.fechar();
          this.avisarErro(resposta);
        });
    }

    // A loja responde: o modal mostra o chamado atualizado (respondido, sem prazo) e a lista recarrega. Em erro o toast avisa e
    // o modal continua aberto com o texto digitado; no 409 (mudou antes) o detalhe e a lista são relidos.
    responder(texto) {
      if (this.processando) {
        return this.$q.when();
      }
      this.processando = true;
      return this.clienteService.responderChamadoPainel(this.chamado.id, texto)
        .then((chamado) => {
          this.chamado = this.montarLinha(chamado);
          this.onAviso({ texto: 'Resposta enviada ao cliente.', tipo: 'sucesso' });
          this.carregar();
        })
        .catch((resposta) => {
          this.avisarErro(resposta);
          if (resposta && resposta.status === 409) {
            this.ver(this.chamado);
            this.carregar();
          }
          return this.$q.reject(resposta);
        })
        .finally(() => {
          this.processando = false;
        });
    }

    // A confirmação é do container; no sucesso o modal e a lista mostram o chamado encerrado.
    pedirEncerrar() {
      const chamado = this.chamado;
      this.onConfirmar({
        confirmacao: {
          titulo: 'Encerrar chamado',
          mensagem: 'Encerrar o chamado ' + chamado.protocolo + '?',
          detalhe: 'O cliente pode reabri-lo respondendo em até 7 dias.',
          botao: 'Encerrar',
          icone: 'bi-check2-circle',
          perigo: false,
          executar: () => this.clienteService.encerrarChamadoPainel(chamado.id)
            .then(() => {
              this.onAviso({ texto: 'Chamado encerrado.', tipo: 'sucesso' });
              this.carregar();
              if (this.modalAberto && this.chamado && this.chamado.id === chamado.id) {
                this.ver(chamado);
              }
            })
            .catch((resposta) => {
              this.avisarErro(resposta);
              return this.$q.reject(resposta);
            })
        }
      });
    }

    // Fecha o modal e pede ao container para abrir o pedido na seção Pedidos.
    abrirPedido(id) {
      this.fechar();
      this.onAbrirPedido({ id: id });
    }

    // Fecha o modal e descarta a resposta de detalhe que ainda não chegou.
    fechar() {
      this.requisicaoDetalhe++;
      this.modalAberto = false;
      this.carregandoDetalhe = false;
      this.chamado = null;
    }

    // Mostra o erro da API no toast, menos o 401 (a sessão expirada já leva ao login).
    avisarErro(resposta) {
      if (!resposta || resposta.status !== 401) {
        this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
      }
    }

  }

  angular
    .module('luci.secao-atendimento')
    .controller('SecaoAtendimentoController', SecaoAtendimentoController);
})();
