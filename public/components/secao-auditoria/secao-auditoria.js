(() => {
  'use strict';

  // <app-secao-auditoria ativa="secao === 'auditoria'" on-aviso="fn(texto, tipo)">: seção com estado e carga próprios (convenção das
  // seções novas do painel). Lista paginada, buscada, filtrada (ação, autor e período) e ordenada no servidor; recarrega ao abrir a
  // seção. O olho abre o <app-modal-auditoria> com o antes e o depois. Só leitura: o registro nunca se altera nem se apaga.
  const COLUNAS = [
    { campo: 'criadoEm', rotulo: 'Data' },
    { campo: 'autor', rotulo: 'Autor' },
    { campo: 'acaoTexto', rotulo: 'Ação' },
    { campo: 'entidade', rotulo: 'Registro' },
    { campo: 'ip', rotulo: 'IP' }
  ];

  const ATRASO_BUSCA = 400;

  angular
    .module('luci.secao-auditoria', ['luci.core', 'luci.modal-auditoria'])
    .component('appSecaoAuditoria', {
      templateUrl: '/public/components/secao-auditoria/secao-auditoria.html',
      bindings: {
        ativa: '<',
        onAviso: '&'
      },
      controller: 'SecaoAuditoriaController'
    });

  class SecaoAuditoriaController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['ApiService', 'AuditoriaService', 'EstoqueService', 'PAINEL_CONFIG'];
    }

    // Guarda as dependências e inicia o estado da tela.
    constructor(ApiService, AuditoriaService, EstoqueService, PAINEL_CONFIG) {
      this.api = ApiService;
      this.auditoriaService = AuditoriaService;
      this.estoqueService = EstoqueService;
      this.porPagina = PAINEL_CONFIG.porPagina;
      this.colunas = COLUNAS;
      this.acoes = AuditoriaService.acoes;
      this.autores = [{ valor: null, rotulo: 'Todos os autores' }, { valor: 'sistema', rotulo: 'Sistema' }];
      this.atrasoBusca = ATRASO_BUSCA;
      this.acao = null;
      this.autor = null;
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
      this.registro = null;
      this.carregandoRegistro = false;
      this.requisicaoRegistro = 0;
    }

    // Ao abrir a seção, carrega os autores do filtro e a lista.
    $onChanges(mudancas) {
      if (mudancas.ativa && this.ativa) {
        this.carregarAutores();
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

    // O campo de data devolve um Date (ou null se vazio ou incompleto); a API recebe AAAA-MM-DD no dia local escolhido.
    formatarDia(data) {
      if (!(data instanceof Date) || isNaN(data.getTime())) {
        return null;
      }
      const mes = String(data.getMonth() + 1).padStart(2, '0');
      const dia = String(data.getDate()).padStart(2, '0');
      return data.getFullYear() + '-' + mes + '-' + dia;
    }

    // As opções do filtro de autor: todos, o Sistema e os usuários que já têm registros. Falha aqui só deixa o filtro sem os nomes.
    carregarAutores() {
      this.auditoriaService.autores().then((usuarios) => {
        this.autores = [{ valor: null, rotulo: 'Todos os autores' }, { valor: 'sistema', rotulo: 'Sistema' }]
          .concat((usuarios || []).map((u) => ({ valor: String(u.id), rotulo: u.nome })));
      }).catch(angular.noop);
    }

    // Só a última consulta vale: a resposta de uma consulta antiga que chega depois é descartada. Se a página pedida passou
    // do fim (ex.: a lista encolheu), pede a última.
    carregar() {
      const numero = ++this.requisicao;
      this.carregando = true;
      return this.auditoriaService.listarPagina({
        acao: this.acao,
        autor: this.autor,
        de: this.formatarDia(this.de),
        ate: this.formatarDia(this.ate),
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
        this.linhas = resultado.itens.map((r) => Object.assign({}, r, {
          data: this.auditoriaService.formatarData(r.criadoEm),
          registroTexto: this.auditoriaService.rotuloRegistro(r)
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

    // Abre o modal e busca o registro com o antes e o depois; se o modal for fechado antes da resposta, ela é descartada.
    ver(linha) {
      const numero = ++this.requisicaoRegistro;
      this.registro = null;
      this.carregandoRegistro = true;
      this.modalAberto = true;
      this.auditoriaService.detalhe(linha.id)
        .then((registro) => {
          if (numero === this.requisicaoRegistro) {
            this.registro = registro;
            this.carregandoRegistro = false;
          }
        })
        .catch((resposta) => {
          if (numero !== this.requisicaoRegistro) {
            return;
          }
          this.fechar();
          if (!resposta || resposta.status !== 401) {
            this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
          }
        });
    }

    // Fecha o modal e descarta a resposta do registro que ainda não chegou.
    fechar() {
      this.requisicaoRegistro++;
      this.modalAberto = false;
      this.carregandoRegistro = false;
      this.registro = null;
    }

  }

  angular
    .module('luci.secao-auditoria')
    .controller('SecaoAuditoriaController', SecaoAuditoriaController);
})();
