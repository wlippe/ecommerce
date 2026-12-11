(() => {
  'use strict';

  // <app-secao-avaliacoes ativa="secao === 'avaliacoes'" on-abrir-pedido="fn(id)" on-aviso="fn(texto, tipo)">: moderação das avaliações dos produtos
  // (E54; funcionalidade isolada). Seção com estado e carga próprios (convenção das seções novas do painel): lista paginada, buscada
  // (produto, nome ou e-mail do cliente), filtrada por situação (padrão: em análise) e ordenada no servidor; recarrega ao abrir. O olho abre
  // o <app-modal-moderacao> (aprovar, recusar com motivo, responder); o olho do pedido fecha o modal e pede ao container para abrir o pedido.
  // Sem exclusão: recusar tira a avaliação da loja. O toast é do container.
  const COLUNAS = [
    { campo: 'criadoEm', rotulo: 'Data' },
    { campo: 'produto', rotulo: 'Produto' },
    { campo: 'cliente', rotulo: 'Cliente' },
    { campo: 'nota', rotulo: 'Nota' },
    { campo: 'situacao', rotulo: 'Situação' }
  ];

  const FILTROS = [
    { valor: '1', rotulo: 'Em análise' },
    { valor: '2', rotulo: 'Publicadas' },
    { valor: '3', rotulo: 'Recusadas' },
    { valor: 'todas', rotulo: 'Todas' }
  ];

  const ATRASO_BUSCA = 400;

  angular
    .module('luci.secao-avaliacoes', ['luci.core', 'luci.status', 'luci.modal-moderacao'])
    .component('appSecaoAvaliacoes', {
      templateUrl: '/public/components/secao-avaliacoes/secao-avaliacoes.html',
      bindings: {
        ativa: '<',
        onAbrirPedido: '&',
        onAviso: '&'
      },
      controller: 'SecaoAvaliacoesController'
    });

  class SecaoAvaliacoesController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['ApiService', 'AvaliacaoService', 'EstoqueService', 'PedidoService', 'PAINEL_CONFIG'];
    }

    // Guarda as dependências e inicia o estado da tela.
    constructor(ApiService, AvaliacaoService, EstoqueService, PedidoService, PAINEL_CONFIG) {
      this.api = ApiService;
      this.avaliacaoService = AvaliacaoService;
      this.estoqueService = EstoqueService;
      this.pedidoService = PedidoService;
      this.porPagina = PAINEL_CONFIG.porPagina;
      this.colunas = COLUNAS;
      this.filtros = FILTROS;
      this.atrasoBusca = ATRASO_BUSCA;
      this.situacao = '1';
      this.filtro = { termo: '' };
      this.ordem = null;
      this.pagina = 1;
      this.totalPaginas = 1;
      this.linhas = [];
      this.carregando = false;
      this.requisicao = 0;
      this.modalAberto = false;
      this.avaliacao = null;
      this.carregandoDetalhe = false;
      this.requisicaoDetalhe = 0;
      this.processando = false;
    }

    // Recarrega a lista ao abrir a seção.
    $onChanges(mudancas) {
      if (mudancas.ativa && this.ativa) {
        this.carregar();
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
      return this.avaliacaoService.listarPagina({
        situacao: this.situacao,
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
        this.linhas = resultado.itens.map((a) => this.montarLinha(a));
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

    // Linha da lista: a avaliação com data, estrelas e classe da situação já formatadas.
    montarLinha(avaliacao) {
      return Object.assign({}, avaliacao, {
        data: this.pedidoService.formatarData(avaliacao.criadoEm, true),
        estrelas: this.avaliacaoService.estrelas(avaliacao.nota),
        classe: this.avaliacaoService.classeSituacao(avaliacao.situacao)
      });
    }

    // Abre o modal e busca o detalhe; se o modal for fechado antes da resposta, ela é descartada.
    ver(linha) {
      const numero = ++this.requisicaoDetalhe;
      this.avaliacao = null;
      this.carregandoDetalhe = true;
      this.modalAberto = true;
      this.avaliacaoService.detalhe(linha.id)
        .then((avaliacao) => {
          if (numero === this.requisicaoDetalhe) {
            this.avaliacao = this.montarLinha(avaliacao);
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

    // Aprova (sem motivo) ou recusa (motivo obrigatório); no sucesso o modal mostra a avaliação nova e a lista recarrega.
    // Em erro o toast avisa e, no 409 (outra pessoa moderou antes), o detalhe e a lista são relidos.
    moderar(acao, motivo) {
      return this.executar(this.avaliacaoService.moderar(this.avaliacao.id, acao, motivo, this.avaliacao.atualizadoEm),
        acao === 'aprovar' ? 'Avaliação aprovada: já aparece na loja.' : 'Avaliação recusada: fora da loja.');
    }

    // Publica a resposta da loja à avaliação (vazia remove a resposta).
    responder(resposta) {
      return this.executar(this.avaliacaoService.responder(this.avaliacao.id, resposta),
        resposta ? 'Resposta publicada.' : 'Resposta removida.');
    }

    // Roda uma ação de moderação por vez: atualiza o modal e a lista; no 409 relê o detalhe.
    executar(promessa, mensagem) {
      if (this.processando) {
        return promessa;
      }
      this.processando = true;
      return promessa
        .then((avaliacao) => {
          this.avaliacao = this.montarLinha(avaliacao);
          this.onAviso({ texto: mensagem, tipo: 'sucesso' });
          return this.carregar();
        })
        .catch((resposta) => {
          this.avisarErro(resposta);
          if (resposta && resposta.status === 409) {
            this.ver(this.avaliacao);
            this.carregar();
          }
        })
        .finally(() => {
          this.processando = false;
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
      this.avaliacao = null;
    }

    // Mostra o erro da API no toast, menos o 401 (a sessão expirada já leva ao login).
    avisarErro(resposta) {
      if (!resposta || resposta.status !== 401) {
        this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
      }
    }

  }

  angular
    .module('luci.secao-avaliacoes')
    .controller('SecaoAvaliacoesController', SecaoAvaliacoesController);
})();
