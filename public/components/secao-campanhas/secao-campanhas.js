(() => {
  'use strict';

  // <app-secao-campanhas ativa="secao === 'campanhas'" on-aviso="fn(texto, tipo)" on-confirmar="fn(confirmacao)">: campanhas de e-mail
  // (E56; funcionalidade isolada, só o Dono). Seção com estado e carga próprios: lista paginada, buscada (assunto) e ordenada no
  // servidor. "Adicionar" e o lápis (só rascunho) abrem o <app-modal-campanha>; "Iniciar envio" e "Cancelar" passam pelo
  // <app-modal-confirm> do container. "Processar agora" roda a fila de tarefas à mão (D28). Sem exclusão. O toast é do container.
  const COLUNAS = [
    { campo: 'assunto', rotulo: 'Assunto', ordenavel: true },
    { campo: 'segmento', rotulo: 'Público', ordenavel: true },
    { campo: 'situacao', rotulo: 'Situação', ordenavel: true },
    { campo: 'destinatarios', rotulo: 'Destinatários', ordenavel: true },
    { campo: 'enviados', rotulo: 'Enviados / falhas', ordenavel: false },
    { campo: 'iniciadaEm', rotulo: 'Iniciada', ordenavel: false },
    { campo: 'atualizadoEm', rotulo: 'Atualizada em', ordenavel: true }
  ];

  // Rascunho, enviando, concluída, cancelada.
  const CLASSES = { 1: 'low', 2: 'ok', 3: 'ok', 4: 'out' };
  const ATRASO_BUSCA = 400;

  angular
    .module('luci.secao-campanhas', ['luci.core', 'luci.modal-campanha'])
    .component('appSecaoCampanhas', {
      templateUrl: '/public/components/secao-campanhas/secao-campanhas.html',
      bindings: {
        ativa: '<',
        onAviso: '&',
        onConfirmar: '&'
      },
      controller: 'SecaoCampanhasController'
    });

  class SecaoCampanhasController {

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
      this.atrasoBusca = ATRASO_BUSCA;
      this.filtro = { termo: '' };
      this.ordem = null;
      this.pagina = 1;
      this.totalPaginas = 1;
      this.linhas = [];
      this.carregando = false;
      this.requisicao = 0;
      this.modalAberto = false;
      this.campanhaAberta = null;
      this.salvando = false;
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

    // Só a última consulta vale; se a página pedida passou do fim, pede a última.
    carregar() {
      const numero = ++this.requisicao;
      this.carregando = true;
      const params = {
        busca: this.filtro.termo,
        ordem: this.ordem ? this.ordem.campo : null,
        direcao: this.ordem ? (this.ordem.crescente ? 'asc' : 'desc') : null,
        pagina: this.pagina,
        por_pagina: this.porPagina
      };
      return this.clienteService.listarCampanhas(params).then((resultado) => {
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

    // Linha da lista: a campanha com a classe da situação e as datas já formatadas.
    montarLinha(campanha) {
      return Object.assign({}, campanha, {
        classe: CLASSES[campanha.situacao] || 'out',
        iniciada: campanha.iniciadaEm ? this.pedidoService.formatarData(campanha.iniciadaEm, true) : '—',
        concluida: campanha.concluidaEm ? this.pedidoService.formatarData(campanha.concluidaEm, true) : '',
        atualizacao: this.pedidoService.formatarData(campanha.atualizadoEm, true)
      });
    }

    // Abre o modal vazio para cadastrar um registro novo.
    novo() {
      this.campanhaAberta = null;
      this.modalAberto = true;
    }

    // Edita o próprio registro da linha (o modal recebe uma cópia nova a cada abertura).
    editar(campanha) {
      this.campanhaAberta = Object.assign({}, campanha);
      this.modalAberto = true;
    }

    // Fecha o modal da campanha.
    fechar() {
      this.modalAberto = false;
    }

    // Em erro o toast avisa e o modal continua aberto.
    salvar(campanha) {
      if (this.salvando) {
        return;
      }
      this.salvando = true;
      this.clienteService.salvarCampanha(campanha)
        .then(() => {
          this.modalAberto = false;
          this.onAviso({ texto: 'Campanha salva.', tipo: 'sucesso' });
          return this.carregar();
        })
        .catch((resposta) => this.avisarErro(resposta))
        .finally(() => {
          this.salvando = false;
        });
    }

    // A confirmação diz quantos vão receber (prévia do público agora); no erro o toast avisa e a confirmação continua aberta.
    iniciar(campanha) {
      this.clienteService.previaCampanha(campanha.segmento).then((previa) => {
        this.onConfirmar({
          confirmacao: {
            titulo: 'Iniciar envio',
            mensagem: 'Iniciar o envio de "' + campanha.assunto + '" para ' + previa.quantidade + ' destinatário(s)?',
            detalhe: 'Só recebe quem aceitou a newsletter. O envio sai em lotes pela fila de tarefas e não pode ser editado depois de iniciado.',
            perigo: false,
            icone: 'bi-send',
            botao: 'Iniciar envio',
            processando: 'Iniciando…',
            executar: () => this.clienteService.iniciarCampanha(campanha.id)
              .then(() => {
                this.onAviso({ texto: 'Envio iniciado.', tipo: 'sucesso' });
                return this.carregar();
              })
              .catch((resposta) => {
                this.avisarErro(resposta);
                return this.$q.reject(resposta);
              })
          }
        });
      }).catch((resposta) => this.avisarErro(resposta));
    }

    // Pede a confirmação do container e cancela a campanha; no erro o toast avisa e a confirmação continua aberta.
    cancelar(campanha) {
      this.onConfirmar({
        confirmacao: {
          titulo: 'Cancelar campanha',
          mensagem: 'Cancelar a campanha "' + campanha.assunto + '"?',
          detalhe: 'Os e-mails que ainda não foram registrados não serão enviados. Esta ação não pode ser desfeita.',
          icone: 'bi-x-circle',
          botao: 'Cancelar campanha',
          processando: 'Cancelando…',
          executar: () => this.clienteService.cancelarCampanha(campanha.id)
            .then(() => {
              this.onAviso({ texto: 'Campanha cancelada.', tipo: 'sucesso' });
              return this.carregar();
            })
            .catch((resposta) => {
              this.avisarErro(resposta);
              return this.$q.reject(resposta);
            })
        }
      });
    }

    // Roda a fila na hora e resume o que foi feito (só contagens).
    processarAgora() {
      if (this.processando) {
        return;
      }
      this.processando = true;
      this.clienteService.processarAgora()
        .then((r) => {
          this.onAviso({
            texto: r.expirados + ' pedidos expirados, ' + r.carrinhosRegistrados + ' e-mails de carrinho, '
              + r.campanhasRegistradas + ' e-mails de campanha registrados.'
              + (r.falhas ? ' ' + r.falhas + ' falha(s): veja o log.' : ''),
            tipo: r.falhas ? 'aviso' : 'sucesso'
          });
          return this.carregar();
        })
        .catch((resposta) => this.avisarErro(resposta))
        .finally(() => {
          this.processando = false;
        });
    }

    // Mostra o erro da API no toast, menos o 401 (a sessão expirada já leva ao login).
    avisarErro(resposta) {
      if (!resposta || resposta.status !== 401) {
        this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
      }
    }

  }

  angular
    .module('luci.secao-campanhas')
    .controller('SecaoCampanhasController', SecaoCampanhasController);
})();
