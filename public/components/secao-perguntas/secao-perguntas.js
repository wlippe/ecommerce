(() => {
  'use strict';

  // <app-secao-perguntas ativa="secao === 'perguntas'" on-aviso="fn(texto, tipo)" on-confirmar="fn(confirmacao)">: seção com estado e carga
  // próprios (convenção das seções novas do painel). Perguntas frequentes da loja: lista paginada, buscada e ordenada no servidor;
  // "Adicionar" e o lápis abrem o <app-modal-pergunta>; as setas trocam a posição com a vizinha (só com a ordem da loja e sem busca);
  // a exclusão passa pelo <app-modal-confirm> do container. O toast é do container.
  const COLUNAS = [
    { campo: 'ordem', rotulo: 'Ordem' },
    { campo: 'pergunta', rotulo: 'Pergunta' },
    { campo: 'ativo', rotulo: 'Situação' },
    { campo: 'atualizadoEm', rotulo: 'Atualizada em' }
  ];

  const ATRASO_BUSCA = 400;

  angular
    .module('luci.secao-perguntas', ['luci.core', 'luci.modal-pergunta'])
    .component('appSecaoPerguntas', {
      templateUrl: '/public/components/secao-perguntas/secao-perguntas.html',
      bindings: {
        ativa: '<',
        onAviso: '&',
        onConfirmar: '&'
      },
      controller: 'SecaoPerguntasController'
    });

  class SecaoPerguntasController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$q', 'ApiService', 'PaginaService', 'PedidoService', 'EstoqueService', 'PAINEL_CONFIG'];
    }

    // Guarda os serviços e inicia o estado da lista de perguntas.
    constructor($q, ApiService, PaginaService, PedidoService, EstoqueService, PAINEL_CONFIG) {
      this.$q = $q;
      this.api = ApiService;
      this.paginaService = PaginaService;
      this.pedidoService = PedidoService;
      this.estoqueService = EstoqueService;
      this.porPagina = PAINEL_CONFIG.porPagina;
      this.colunas = COLUNAS;
      this.atrasoBusca = ATRASO_BUSCA;
      this.filtro = { termo: '' };
      this.ordem = null;
      this.pagina = 1;
      this.totalPaginas = 1;
      this.linhas = [];
      this.carregando = false;
      this.movendo = false;
      this.requisicao = 0;
      this.modalAberto = false;
      this.perguntaAberta = null;
      this.salvando = false;
    }

    // Carrega a lista quando a seção passa a ficar ativa.
    $onChanges(mudancas) {
      if (mudancas.ativa && this.ativa) {
        this.carregar();
      }
    }

    // Guarda o termo da busca e volta para a primeira página.
    filtrar(filtro) {
      this.filtro = filtro;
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

    // As setas só valem vendo a lista na ordem da loja (sem busca e sem outra ordenação).
    isOrdemDaLoja() {
      return !this.filtro.termo && (!this.ordem || (this.ordem.campo === 'ordem' && this.ordem.crescente));
    }

    // Indica se a seta de subir vale para a linha (não vale na primeira da lista).
    podeSubir(indice) {
      return this.isOrdemDaLoja() && !this.movendo && !(this.pagina === 1 && indice === 0);
    }

    // Indica se a seta de descer vale para a linha (não vale na última da lista).
    podeDescer(indice) {
      return this.isOrdemDaLoja() && !this.movendo && !(this.pagina === this.totalPaginas && indice === this.linhas.length - 1);
    }

    // Só a última consulta vale: a resposta de uma consulta antiga que chega depois é descartada. Se a página pedida passou
    // do fim, pede a última.
    carregar() {
      const numero = ++this.requisicao;
      this.carregando = true;
      return this.paginaService.listarPerguntasPagina({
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
        this.linhas = resultado.itens.map((p) => Object.assign({}, p, {
          data: this.pedidoService.formatarData(p.atualizadoEm, true)
        }));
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

    // Abre o modal vazio para cadastrar uma pergunta.
    novo() {
      this.perguntaAberta = null;
      this.modalAberto = true;
    }

    // Edita o próprio registro da linha (o modal recebe uma cópia nova a cada abertura).
    editar(pergunta) {
      this.perguntaAberta = Object.assign({}, pergunta);
      this.modalAberto = true;
    }

    // Fecha o modal.
    fechar() {
      this.modalAberto = false;
    }

    // Em erro o toast avisa e o modal continua aberto.
    salvar(pergunta) {
      if (this.salvando) {
        return;
      }
      this.salvando = true;
      this.paginaService.salvarPergunta(pergunta)
        .then(() => {
          this.modalAberto = false;
          this.onAviso({ texto: 'Pergunta salva.', tipo: 'sucesso' });
          return this.carregar();
        })
        .catch((resposta) => this.avisarErro(resposta))
        .finally(() => {
          this.salvando = false;
        });
    }

    // Troca a posição com a vizinha ('subir' ou 'descer') e recarrega a lista de qualquer jeito.
    mover(pergunta, direcao) {
      if (this.movendo) {
        return;
      }
      this.movendo = true;
      this.paginaService.moverPergunta(pergunta, direcao)
        .catch((resposta) => this.avisarErro(resposta))
        .then(() => this.carregar())
        .finally(() => {
          this.movendo = false;
        });
    }

    // A confirmação abre no modal do container; no erro o toast avisa e a confirmação continua aberta.
    excluir(pergunta) {
      this.onConfirmar({
        confirmacao: {
          titulo: 'Excluir pergunta',
          mensagem: 'Excluir a pergunta "' + pergunta.pergunta + '"?',
          detalhe: 'Ela deixa de aparecer na loja. Esta ação não pode ser desfeita.',
          executar: () => this.paginaService.removerPergunta(pergunta)
            .then(() => {
              this.onAviso({ texto: 'Pergunta excluída.', tipo: 'sucesso' });
              return this.carregar();
            })
            .catch((resposta) => {
              this.avisarErro(resposta);
              return this.$q.reject(resposta);
            })
        }
      });
    }

    // Mostra o erro da API no toast, exceto o 401 (a sessão expirou e o login assume).
    avisarErro(resposta) {
      if (!resposta || resposta.status !== 401) {
        this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
      }
    }

  }

  angular
    .module('luci.secao-perguntas')
    .controller('SecaoPerguntasController', SecaoPerguntasController);
})();
