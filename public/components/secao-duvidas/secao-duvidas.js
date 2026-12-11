(() => {
  'use strict';

  // <app-secao-duvidas ativa="secao === 'duvidas'" on-aviso="fn(texto, tipo)" on-confirmar="fn(confirmacao)">: moderação das dúvidas dos produtos
  // (E58; funcionalidade isolada). Seção com estado e carga próprios (convenção das seções novas do painel): lista paginada, buscada
  // (produto, pergunta ou nome do cliente), filtrada por situação (padrão: pendentes) e ordenada no servidor; recarrega ao abrir. O olho
  // abre o <app-modal-duvida> (responder = publicar, recusar com a confirmação no <app-modal-confirm> do container). Sem exclusão.
  const COLUNAS = [
    { campo: 'criadoEm', rotulo: 'Data' },
    { campo: 'produto', rotulo: 'Produto' },
    { campo: 'cliente', rotulo: 'Cliente' },
    { campo: 'pergunta', rotulo: 'Pergunta', semOrdem: true },
    { campo: 'situacao', rotulo: 'Situação' }
  ];

  const FILTROS = [
    { valor: '1', rotulo: 'Pendentes' },
    { valor: '2', rotulo: 'Publicadas' },
    { valor: '3', rotulo: 'Recusadas' },
    { valor: 'todas', rotulo: 'Todas' }
  ];

  const ATRASO_BUSCA = 400;
  const TAMANHO_RESUMO = 80;

  angular
    .module('luci.secao-duvidas', ['luci.core', 'luci.status', 'luci.modal-duvida'])
    .component('appSecaoDuvidas', {
      templateUrl: '/public/components/secao-duvidas/secao-duvidas.html',
      bindings: {
        ativa: '<',
        onAviso: '&',
        onConfirmar: '&'
      },
      controller: 'SecaoDuvidasController'
    });

  class SecaoDuvidasController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$q', 'ApiService', 'AvaliacaoService', 'EstoqueService', 'PedidoService', 'PAINEL_CONFIG'];
    }

    // Guarda as dependências e inicia o estado da tela.
    constructor($q, ApiService, AvaliacaoService, EstoqueService, PedidoService, PAINEL_CONFIG) {
      this.$q = $q;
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
      this.duvida = null;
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
      return this.avaliacaoService.listarDuvidasPainel({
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
        this.linhas = resultado.itens.map((d) => this.montarLinha(d));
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

    // Linha da lista: a dúvida com datas, resumo da pergunta e classe da situação já formatados.
    montarLinha(duvida) {
      const pergunta = String(duvida.pergunta || '');
      return Object.assign({}, duvida, {
        data: this.pedidoService.formatarData(duvida.criadoEm, true),
        respondida: this.pedidoService.formatarData(duvida.respondidoEm, true),
        resumo: pergunta.length > TAMANHO_RESUMO ? pergunta.slice(0, TAMANHO_RESUMO).trim() + '…' : pergunta,
        classe: this.avaliacaoService.classeSituacao(duvida.situacao)
      });
    }

    // Abre o modal e busca o detalhe; se o modal for fechado antes da resposta, ela é descartada.
    ver(linha) {
      const numero = ++this.requisicaoDetalhe;
      this.duvida = null;
      this.carregandoDetalhe = true;
      this.modalAberto = true;
      this.avaliacaoService.detalharDuvidaPainel(linha.id)
        .then((duvida) => {
          if (numero === this.requisicaoDetalhe) {
            this.duvida = this.montarLinha(duvida);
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

    // Publica a resposta; no sucesso o modal mostra a dúvida nova e a lista recarrega. Em erro o toast avisa e, no 409 (outra pessoa
    // mexeu antes), o detalhe e a lista são relidos.
    responder(resposta) {
      return this.executar(this.avaliacaoService.responderDuvida(this.duvida.id, resposta), 'Resposta publicada.');
    }

    // A confirmação abre no modal do container; no erro o toast avisa e a confirmação continua aberta.
    recusar() {
      const duvida = this.duvida;
      this.onConfirmar({
        confirmacao: {
          titulo: 'Recusar dúvida',
          mensagem: 'Recusar a dúvida de ' + duvida.cliente + ' sobre "' + duvida.produto + '"?',
          detalhe: 'Ela deixa de aparecer na loja e o cliente não é avisado.',
          botao: 'Recusar',
          icone: 'bi-x-lg',
          executar: () => this.avaliacaoService.recusarDuvida(duvida.id)
            .then((nova) => {
              if (this.duvida && this.duvida.id === duvida.id) {
                this.duvida = this.montarLinha(nova);
              }
              this.onAviso({ texto: 'Dúvida recusada: fora da loja.', tipo: 'sucesso' });
              return this.carregar();
            })
            .catch((resposta) => {
              this.avisarErro(resposta);
              return this.$q.reject(resposta);
            })
        }
      });
    }

    // Roda uma ação de moderação por vez: atualiza o modal e a lista; no 409 relê o detalhe.
    executar(promessa, mensagem) {
      if (this.processando) {
        return promessa;
      }
      this.processando = true;
      return promessa
        .then((duvida) => {
          this.duvida = this.montarLinha(duvida);
          this.onAviso({ texto: mensagem, tipo: 'sucesso' });
          return this.carregar();
        })
        .catch((resposta) => {
          this.avisarErro(resposta);
          if (resposta && resposta.status === 409) {
            this.ver(this.duvida);
            this.carregar();
          }
        })
        .finally(() => {
          this.processando = false;
        });
    }

    // Fecha o modal e descarta a resposta de detalhe que ainda não chegou.
    fechar() {
      this.requisicaoDetalhe++;
      this.modalAberto = false;
      this.carregandoDetalhe = false;
      this.duvida = null;
    }

    // Mostra o erro da API no toast, menos o 401 (a sessão expirada já leva ao login).
    avisarErro(resposta) {
      if (!resposta || resposta.status !== 401) {
        this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
      }
    }

  }

  angular
    .module('luci.secao-duvidas')
    .controller('SecaoDuvidasController', SecaoDuvidasController);
})();
