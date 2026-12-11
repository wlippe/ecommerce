(() => {
  'use strict';

  // <app-secao-promocoes ativa="secao === 'promocoes'" categorias="categorias" on-aviso="fn(texto, tipo)" on-confirmar="fn(confirmacao)">:
  // seção com estado e carga próprios (E53, funcionalidade isolada). Promoções em lista paginada, buscada e ordenada no servidor, com a
  // situação calculada; "Adicionar" e o lápis abrem o <app-modal-promocao>; a exclusão passa pelo <app-modal-confirm> do container.
  const COLUNAS = [
    { campo: 'nome', rotulo: 'Nome' },
    { campo: 'tipo', rotulo: 'Regra' },
    { campo: 'fim', rotulo: 'Validade' },
    { campo: 'ordem', rotulo: 'Prioridade' },
    { campo: 'ativo', rotulo: 'Situação' },
    { campo: 'atualizadoEm', rotulo: 'Atualizado em' }
  ];
  const ATRASO_BUSCA = 400;

  angular
    .module('luci.secao-promocoes', ['luci.core', 'luci.modal-promocao'])
    .component('appSecaoPromocoes', {
      templateUrl: '/public/components/secao-promocoes/secao-promocoes.html',
      bindings: {
        ativa: '<',
        categorias: '<',
        onAviso: '&',
        onConfirmar: '&'
      },
      controller: 'SecaoPromocoesController'
    });

  class SecaoPromocoesController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$q', 'ApiService', 'PedidoService', 'EstoqueService', 'PAINEL_CONFIG'];
    }

    // Guarda os serviços e inicia o estado da lista de promoções.
    constructor($q, ApiService, PedidoService, EstoqueService, PAINEL_CONFIG) {
      this.$q = $q;
      this.api = ApiService;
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
      this.requisicao = 0;
      this.modalAberto = false;
      this.promocaoAberta = null;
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
    iconeOrdem(ordem, campo) {
      return this.estoqueService.iconeOrdem(ordem, campo);
    }

    // Valor de aria-sort do cabeçalho da coluna.
    ariaOrdem(ordem, campo) {
      return this.estoqueService.ariaOrdem(ordem, campo);
    }

    // Só a última consulta vale: a resposta antiga que chega depois é descartada. Página além do fim pede a última.
    carregar() {
      const numero = ++this.requisicao;
      this.carregando = true;
      const params = {
        pagina: this.pagina,
        por_pagina: this.porPagina,
        busca: this.filtro.termo,
        ordem: this.ordem ? this.ordem.campo : null,
        direcao: this.ordem ? (this.ordem.crescente ? 'asc' : 'desc') : null
      };
      return this.pedidoService.listarPromocoes(params).then((resultado) => {
        if (numero !== this.requisicao) {
          return null;
        }
        const totalPaginas = Math.max(1, Math.ceil(resultado.meta.total / (resultado.meta.porPagina || this.porPagina)));
        if (this.pagina > totalPaginas) {
          this.pagina = totalPaginas;
          return this.carregar();
        }
        this.linhas = resultado.itens.map((p) => Object.assign({}, p, {
          validade: this.validade(p),
          classe: this.pedidoService.classePromocao(p.situacao),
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

    // "01/12/2026 a 31/12/2026", "Até 31/12/2026", "A partir de 01/12/2026" ou "Sem prazo".
    validade(promocao) {
      const data = (texto) => texto ? texto.split('-').reverse().join('/') : '';
      if (promocao.inicio && promocao.fim) {
        return data(promocao.inicio) + ' a ' + data(promocao.fim);
      }
      if (promocao.fim) {
        return 'Até ' + data(promocao.fim);
      }
      if (promocao.inicio) {
        return 'A partir de ' + data(promocao.inicio);
      }
      return 'Sem prazo';
    }

    // Abre o modal vazio para cadastrar uma promoção.
    novo() {
      this.promocaoAberta = null;
      this.modalAberto = true;
    }

    // Edita o próprio registro da linha (o modal recebe uma cópia nova a cada abertura).
    editar(promocao) {
      this.promocaoAberta = Object.assign({}, promocao);
      this.modalAberto = true;
    }

    // Fecha o modal.
    fechar() {
      this.modalAberto = false;
    }

    // Em erro o toast avisa e o modal continua aberto.
    salvar(promocao) {
      if (this.salvando) {
        return;
      }
      this.salvando = true;
      this.pedidoService.salvarPromocao(promocao)
        .then(() => {
          this.modalAberto = false;
          this.onAviso({ texto: 'Promoção salva.', tipo: 'sucesso' });
          return this.carregar();
        })
        .catch((resposta) => this.avisarErro(resposta))
        .finally(() => {
          this.salvando = false;
        });
    }

    // Pede ao container a confirmação da exclusão; no sucesso recarrega a lista.
    excluir(promocao) {
      this.onConfirmar({
        confirmacao: {
          titulo: 'Excluir promoção',
          mensagem: 'Excluir a promoção "' + promocao.nome + '"?',
          detalhe: 'Os pedidos já feitos guardam o nome e o valor dela e não mudam. Esta ação não pode ser desfeita.',
          executar: () => this.pedidoService.removerPromocao(promocao)
            .then(() => {
              this.onAviso({ texto: 'Promoção excluída.', tipo: 'sucesso' });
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
    .module('luci.secao-promocoes')
    .controller('SecaoPromocoesController', SecaoPromocoesController);
})();
