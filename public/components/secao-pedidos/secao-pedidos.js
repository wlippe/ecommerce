(() => {
  'use strict';

  // <app-secao-pedidos ativa="secao === 'pedidos'" abrir="{id}" on-aviso="fn(texto, tipo)" on-confirmar="fn(confirmacao)">: seção com estado e
  // carga próprios (convenção das seções novas do painel). Lista paginada, buscada, filtrada (situação e período) e ordenada no
  // servidor; recarrega ao abrir a seção. O olho abre o <app-modal-pedido> com o detalhe e as ações, que passam pelo
  // <app-modal-confirm> do container (on-confirmar); depois de cada ação, toast e recarga do detalhe e da lista. "Exportar CSV" baixa
  // os pedidos com os filtros atuais (GET /api/pedidos/painel/csv); abrir (objeto novo com o id) abre esse pedido, vindo dos alertas.
  // Etiqueta do Melhor Envio (E29): gerar, tentar de novo e cancelar passam pela confirmação; imprimir abre a URL em outra aba.
  const COLUNAS = [
    { campo: 'numero', rotulo: 'Pedido' },
    { campo: 'data', rotulo: 'Data' },
    { campo: 'comprador', rotulo: 'Comprador' },
    { campo: null, rotulo: 'Itens' },
    { campo: 'total', rotulo: 'Total' },
    { campo: 'situacao', rotulo: 'Situação' }
  ];

  const SITUACOES = [
    { valor: null, rotulo: 'Todas as situações' },
    { valor: 1, rotulo: 'Aguardando pagamento' },
    { valor: 2, rotulo: 'Pago' },
    { valor: 3, rotulo: 'Cancelado' },
    { valor: 4, rotulo: 'Expirado' },
    { valor: 5, rotulo: 'Em revisão' },
    { valor: 6, rotulo: 'Concluído' },
    { valor: 'devolucao', rotulo: 'Com devolução em aberto' }
  ];

  // Filtros de devolução e troca (E45): situação (ModelDevolucao::SITUACAO_*) e tipo (TIPO_*).
  const DEVOLUCOES = [
    { valor: null, rotulo: 'Devolução ou troca: todas' },
    { valor: 1, rotulo: 'Solicitada' },
    { valor: 2, rotulo: 'Recebida na loja' },
    { valor: 3, rotulo: 'Concluída (avaliada)' },
    { valor: 4, rotulo: 'Recusada' },
    { valor: 5, rotulo: 'Troca criada' }
  ];
  const TIPOS_DEVOLUCAO = [
    { valor: null, rotulo: 'Todos os tipos' },
    { valor: 1, rotulo: 'Devolução' },
    { valor: 2, rotulo: 'Troca' }
  ];

  const ATRASO_BUSCA = 400;
  // Igual ao LIMITE_CSV do servidor: acima disso a exportação é recusada, então a tela já pede para filtrar.
  const LIMITE_CSV = 20000;

  angular
    .module('luci.secao-pedidos', ['luci.core', 'luci.status', 'luci.modal-pedido'])
    .component('appSecaoPedidos', {
      templateUrl: '/public/components/secao-pedidos/secao-pedidos.html',
      bindings: {
        ativa: '<',
        abrir: '<',
        onAviso: '&',
        onConfirmar: '&'
      },
      controller: 'SecaoPedidosController'
    });

  class SecaoPedidosController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$q', '$window', 'ApiService', 'EstoqueService', 'PedidoService', 'PAINEL_CONFIG'];
    }

    // Guarda os serviços e inicia filtros, ordem, paginação e o estado do modal do pedido.
    constructor($q, $window, ApiService, EstoqueService, PedidoService, PAINEL_CONFIG) {
      this.$q = $q;
      this.$window = $window;
      this.api = ApiService;
      this.estoqueService = EstoqueService;
      this.pedidoService = PedidoService;
      this.porPagina = PAINEL_CONFIG.porPagina;
      this.colunas = COLUNAS;
      this.situacoes = SITUACOES;
      this.devolucoes = DEVOLUCOES;
      this.tiposDevolucao = TIPOS_DEVOLUCAO;
      this.devolucaoSituacao = null;
      this.devolucaoTipo = null;
      this.atrasoBusca = ATRASO_BUSCA;
      this.situacao = null;
      this.de = null;
      this.ate = null;
      this.filtro = { termo: '' };
      this.ordem = null;
      this.pagina = 1;
      this.totalPaginas = 1;
      this.total = 0;
      this.linhas = [];
      this.carregando = false;
      this.requisicao = 0;
      this.modalAberto = false;
      this.pedido = null;
      this.carregandoPedido = false;
      this.consultando = false;
      this.etiquetando = false;
      this.requisicaoPedido = 0;
    }

    // Carrega a lista ao ativar a seção e abre o pedido pedido pelos alertas.
    $onChanges(mudancas) {
      if (mudancas.ativa && this.ativa) {
        this.carregar();
      }
      if (mudancas.abrir && this.abrir && this.abrir.id) {
        this.ver(this.abrir);
      }
    }

    // Filtros e ordem atuais na forma da query string (a lista e o CSV usam os mesmos).
    lerFiltros() {
      const comDevolucao = this.situacao === 'devolucao';
      return {
        situacao: comDevolucao ? null : this.situacao,
        devolucao: comDevolucao ? 1 : null,
        de: this.formatarDia(this.de),
        ate: this.formatarDia(this.ate),
        devolucao_situacao: this.devolucaoSituacao,
        devolucao_tipo: this.devolucaoTipo,
        busca: this.filtro.termo,
        ordem: this.ordem ? this.ordem.campo : null,
        direcao: this.ordem ? (this.ordem.crescente ? 'asc' : 'desc') : null
      };
    }

    // Baixa o CSV com os filtros atuais: o navegador abre o endereço e o servidor responde com o arquivo (a sessão vai pelo cookie).
    // Sem resultado ou acima do limite o toast avisa antes, para o navegador não abrir uma resposta de erro.
    exportar() {
      if (!this.total) {
        this.onAviso({ texto: 'Nenhum pedido para exportar.', tipo: 'erro' });
        return;
      }
      if (this.total > LIMITE_CSV) {
        this.onAviso({ texto: 'Há mais de 20.000 pedidos neste filtro. Reduza o período para exportar.', tipo: 'erro' });
        return;
      }
      this.$window.location.assign(this.pedidoService.urlCsv(this.lerFiltros()));
    }

    // Guarda o termo da busca e volta para a primeira página.
    filtrar(filtro) {
      this.filtro = filtro;
      this.pagina = 1;
      this.carregar();
    }

    // Recarrega a lista a partir da primeira página ao mudar um filtro.
    mudarFiltro() {
      this.pagina = 1;
      this.carregar();
    }

    // Alterna a ordenação pela coluna e volta para a primeira página.
    ordenarPor(campo) {
      this.ordem = this.estoqueService.alternarOrdem(this.ordem, campo);
      this.pagina = 1;
      this.carregar();
    }

    // Vai para a página pedida.
    irParaPagina(pagina) {
      this.pagina = pagina;
      this.carregar();
    }

    // Ícone do cabeçalho conforme o sentido da ordenação da coluna.
    iconeOrdem(campo) {
      return this.estoqueService.iconeOrdem(this.ordem, campo);
    }

    // Valor de aria-sort do cabeçalho da coluna.
    ariaOrdem(campo) {
      return this.estoqueService.ariaOrdem(this.ordem, campo);
    }

    // O campo de data devolve um Date (ou null se vazio ou incompleto); a API recebe AAAA-MM-DD no dia local escolhido.
    formatarDia(data) {
      if (!(data instanceof Date) || isNaN(data.getTime())) {
        return null;
      }
      const mes = String(data.getMonth() + 1).padStart(2, '0');
      const dia = String(data.getDate()).padStart(2, '0');
      return data.getFullYear() + '-' + mes + '-' + dia;
    }

    // Só a última consulta vale: a resposta de uma consulta antiga que chega depois é descartada. Se a página pedida passou
    // do fim (ex.: a lista encolheu), pede a última.
    carregar() {
      const numero = ++this.requisicao;
      this.carregando = true;
      return this.pedidoService.listarPainel(Object.assign(this.lerFiltros(), {
        pagina: this.pagina,
        por_pagina: this.porPagina
      })).then((resultado) => {
        if (numero !== this.requisicao) {
          return null;
        }
        const totalPaginas = Math.max(1, Math.ceil(resultado.meta.total / (resultado.meta.porPagina || this.porPagina)));
        if (this.pagina > totalPaginas) {
          this.pagina = totalPaginas;
          return this.carregar();
        }
        this.linhas = resultado.itens.map((p) => Object.assign({}, p, {
          data: this.pedidoService.formatarData(p.criadoEm, true),
          classe: this.pedidoService.classeSituacao(p.situacao),
          classePagamento: this.pedidoService.classePagamento(p.pagamentoSituacao),
          classeEnvio: this.pedidoService.classeEnvio(p.envioSituacao),
          devolucaoAberta: p.devolucaoSituacao === 1 || p.devolucaoSituacao === 2,
          rotuloDevolucao: p.devolucaoTipo === 2 ? 'Troca' : 'Devolução',
          idOriginal: p.idOriginal
        }));
        this.total = resultado.meta.total;
        this.totalPaginas = totalPaginas;
        this.carregando = false;
        return null;
      }).catch((resposta) => {
        if (numero !== this.requisicao) {
          return;
        }
        this.carregando = false;
        if (!resposta || resposta.status !== 401) {
          this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
        }
      });
    }

    // Abre o modal e busca o pedido inteiro; se o modal for fechado antes da resposta, ela é descartada.
    ver(linha) {
      const numero = ++this.requisicaoPedido;
      this.pedido = null;
      this.carregandoPedido = true;
      this.modalAberto = true;
      this.pedidoService.detalharPainel(linha.id)
        .then((pedido) => {
          if (numero === this.requisicaoPedido) {
            this.pedido = pedido;
            this.carregandoPedido = false;
          }
        })
        .catch((resposta) => {
          if (numero !== this.requisicaoPedido) {
            return;
          }
          this.fechar();
          if (!resposta || resposta.status !== 401) {
            this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
          }
        });
    }

    // Toda ação do pedido passa pela confirmação do container; executar() devolve a promessa (no erro o modal de confirmação
    // continua aberto e o toast avisa). Sucesso ou erro recarregam o detalhe (as ações permitidas podem ter mudado) e a lista.
    acao(acao, dados) {
      const pedido = this.pedido;
      if (!pedido) {
        return;
      }
      const textos = this.pedidoService.confirmacaoAcao(acao, pedido, dados);
      this.onConfirmar({
        confirmacao: {
          titulo: textos.titulo,
          mensagem: textos.mensagem,
          detalhe: textos.detalhe,
          botao: textos.botao,
          icone: textos.icone,
          perigo: textos.perigo,
          processando: 'Salvando…',
          executar: () => this.pedidoService.executarAcao(acao, pedido.id, dados).then((atualizado) => {
            this.onAviso(this.pedidoService.avisoAcao(acao, atualizado, textos));
            this.atualizarPedido(atualizado);
            this.carregar();
          }).catch((resposta) => {
            if (!resposta || resposta.status !== 401) {
              this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
            }
            this.recarregarPedido(pedido.id);
            this.carregar();
            return this.$q.reject(resposta);
          })
        }
      });
    }

    // PIX automático: "Consultar pagamento" relê a cobrança no Mercado Pago (sem confirmação: só confere o que já aconteceu lá).
    // A resposta é o detalhe atualizado; sucesso ou erro recarregam a lista.
    consultarPagamento() {
      const pedido = this.pedido;
      if (!pedido || this.consultando) {
        return;
      }
      this.consultando = true;
      this.pedidoService.consultarPagamento(pedido.id).then((atualizado) => {
        const cobranca = atualizado && atualizado.cobranca;
        this.onAviso({ texto: 'Pagamento consultado: ' + (cobranca ? cobranca.situacaoDescricao : 'sem cobrança') + '.', tipo: 'sucesso' });
        this.atualizarPedido(atualizado);
        this.carregar();
      }).catch((resposta) => {
        if (!resposta || resposta.status !== 401) {
          this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
        }
      }).finally(() => {
        this.consultando = false;
      });
    }

    // Etiqueta (E29): gerar, tentar e cancelar pedem confirmação (custo envolvido); imprimir e consultar rastreio vão direto.
    // A resposta é o detalhe atualizado; no erro o toast avisa e o detalhe é recarregado (a etiqueta pode ter ficado em falha).
    etiqueta(acao, dados) {
      const pedido = this.pedido;
      if (!pedido || this.etiquetando) {
        return;
      }
      const textos = this.pedidoService.confirmacaoEtiqueta(acao, pedido);
      if (acao === 'imprimir' || acao === 'rastrear') {
        // A aba nasce no clique (senão o navegador bloqueia o pop-up) e recebe a URL da etiqueta quando ela chega.
        const janela = acao === 'imprimir' ? this.$window.open('', '_blank') : null;
        this.etiquetando = true;
        this.executarEtiqueta(acao, pedido, dados, textos).then((atualizado) => {
          const url = atualizado && atualizado.entrega && atualizado.entrega.etiquetaUrl;
          if (janela && url) {
            janela.opener = null;
            janela.location.href = url;
          } else if (janela) {
            janela.close();
          }
        }).catch(() => {
          if (janela) {
            janela.close();
          }
        }).finally(() => {
          this.etiquetando = false;
        });
        return;
      }
      this.onConfirmar({
        confirmacao: {
          titulo: textos.titulo,
          mensagem: textos.mensagem,
          detalhe: textos.detalhe,
          botao: textos.botao,
          icone: textos.icone,
          perigo: textos.perigo,
          processando: 'Salvando…',
          executar: () => {
            this.etiquetando = true;
            return this.executarEtiqueta(acao, pedido, dados, textos).finally(() => {
              this.etiquetando = false;
            });
          }
        }
      });
    }

    // Executa a ação da etiqueta, avisa por toast e atualiza o detalhe e a lista.
    executarEtiqueta(acao, pedido, dados, textos) {
      return this.pedidoService.executarEtiqueta(acao, pedido.id, dados).then((atualizado) => {
        this.onAviso({ texto: textos.sucesso, tipo: 'sucesso' });
        this.atualizarPedido(atualizado);
        this.carregar();
        return atualizado;
      }).catch((resposta) => {
        if (!resposta || resposta.status !== 401) {
          this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
        }
        this.recarregarPedido(pedido.id);
        this.carregar();
        return this.$q.reject(resposta);
      });
    }

    // A resposta da ação já é o detalhe atualizado; só vale se o mesmo pedido continua aberto.
    atualizarPedido(atualizado) {
      if (this.modalAberto && this.pedido && atualizado && atualizado.id === this.pedido.id) {
        this.requisicaoPedido++;
        this.pedido = atualizado;
      }
    }

    // Relê o detalhe do pedido aberto (descarta resposta antiga ou com o modal fechado).
    recarregarPedido(id) {
      const numero = ++this.requisicaoPedido;
      this.pedidoService.detalharPainel(id).then((pedido) => {
        if (numero === this.requisicaoPedido && this.modalAberto) {
          this.pedido = pedido;
        }
      }).catch(angular.noop);
    }

    // Fecha o modal do pedido e descarta respostas pendentes.
    fechar() {
      this.requisicaoPedido++;
      this.modalAberto = false;
      this.carregandoPedido = false;
      this.consultando = false;
      this.etiquetando = false;
      this.pedido = null;
    }

  }

  angular
    .module('luci.secao-pedidos')
    .controller('SecaoPedidosController', SecaoPedidosController);
})();
