(() => {
  'use strict';

  // <app-secao-cupons ativa="secao === 'cupons'" on-aviso="fn(texto, tipo)" on-confirmar="fn(confirmacao)" on-abrir-pedido="fn(id)">:
  // seção com estado e carga próprios (E52, funcionalidade isolada). Cupons em lista paginada, buscada e ordenada no servidor, com a
  // situação calculada e os usos; "Adicionar" e o lápis abrem o <app-modal-cupom>; a exclusão passa pelo <app-modal-confirm> do
  // container (cupom já usado: 409, desative). "Ver usos" mostra os resgates do cupom; o olho do resgate abre o pedido no painel.
  const COLUNAS = [
    { campo: 'codigo', rotulo: 'Código' },
    { campo: 'tipo', rotulo: 'Desconto' },
    { campo: 'fim', rotulo: 'Validade' },
    { campo: 'usos', rotulo: 'Usos' },
    { campo: 'ativo', rotulo: 'Situação' },
    { campo: 'atualizadoEm', rotulo: 'Atualizado em' }
  ];
  const COLUNAS_RESGATES = [
    { campo: 'idPedido', rotulo: 'Pedido' },
    { campo: 'nome', rotulo: 'Cliente' },
    { campo: 'desconto', rotulo: 'Desconto' },
    { campo: 'criadoEm', rotulo: 'Data' },
    { campo: 'situacao', rotulo: 'Uso' }
  ];
  const ATRASO_BUSCA = 400;

  angular
    .module('luci.secao-cupons', ['luci.core', 'luci.modal-cupom'])
    .component('appSecaoCupons', {
      templateUrl: '/public/components/secao-cupons/secao-cupons.html',
      bindings: {
        ativa: '<',
        onAviso: '&',
        onConfirmar: '&',
        onAbrirPedido: '&'
      },
      controller: 'SecaoCuponsController'
    });

  class SecaoCuponsController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$q', 'ApiService', 'PedidoService', 'EstoqueService', 'PAINEL_CONFIG'];
    }

    // Guarda as dependências e inicia o estado da tela.
    constructor($q, ApiService, PedidoService, EstoqueService, PAINEL_CONFIG) {
      this.$q = $q;
      this.api = ApiService;
      this.pedidoService = PedidoService;
      this.estoqueService = EstoqueService;
      this.porPagina = PAINEL_CONFIG.porPagina;
      this.colunas = COLUNAS;
      this.colunasResgates = COLUNAS_RESGATES;
      this.atrasoBusca = ATRASO_BUSCA;
      this.filtro = { termo: '' };
      this.ordem = null;
      this.pagina = 1;
      this.totalPaginas = 1;
      this.linhas = [];
      this.carregando = false;
      this.requisicao = 0;
      this.modalAberto = false;
      this.cupomAberto = null;
      this.salvando = false;
      // Usos do cupom escolhido em "Ver usos" (null = nenhum aberto).
      this.cupomUsos = null;
      this.usos = { filtro: { termo: '' }, ordem: null, pagina: 1, totalPaginas: 1, linhas: [], carregando: false, requisicao: 0 };
    }

    // Recarrega a lista ao abrir a seção e, se os usos de um cupom estavam abertos, recarrega também os usos.
    $onChanges(mudancas) {
      if (mudancas.ativa && this.ativa) {
        this.carregar();
        if (this.cupomUsos) {
          this.carregarUsos();
        }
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

    // Ícone do cabeçalho conforme a ordem informada da coluna (lista ou usos).
    iconeOrdem(ordem, campo) {
      return this.estoqueService.iconeOrdem(ordem, campo);
    }

    // Valor de aria-sort do cabeçalho conforme a ordem informada da coluna.
    ariaOrdem(ordem, campo) {
      return this.estoqueService.ariaOrdem(ordem, campo);
    }

    // Só a última consulta vale: a resposta antiga que chega depois é descartada. Página além do fim pede a última.
    carregar() {
      const numero = ++this.requisicao;
      this.carregando = true;
      return this.pedidoService.listarCupons(this.montarParams(this.filtro, this.ordem, this.pagina)).then((resultado) => {
        if (numero !== this.requisicao) {
          return null;
        }
        const totalPaginas = this.calcularTotalPaginas(resultado.meta);
        if (this.pagina > totalPaginas) {
          this.pagina = totalPaginas;
          return this.carregar();
        }
        this.linhas = resultado.itens.map((c) => Object.assign({}, c, {
          valorTexto: this.pedidoService.valorCupom(c),
          validade: this.validade(c),
          usosTexto: c.usos + (c.limiteTotal ? ' de ' + c.limiteTotal : ''),
          classe: this.pedidoService.classeCupom(c.situacao),
          data: this.pedidoService.formatarData(c.atualizadoEm, true)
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

    // Parâmetros da consulta paginada: página, busca e ordem.
    montarParams(filtro, ordem, pagina) {
      return {
        pagina: pagina,
        por_pagina: this.porPagina,
        busca: filtro.termo,
        ordem: ordem ? ordem.campo : null,
        direcao: ordem ? (ordem.crescente ? 'asc' : 'desc') : null
      };
    }

    // Total de páginas a partir do total de registros (no mínimo 1).
    calcularTotalPaginas(meta) {
      return Math.max(1, Math.ceil(meta.total / (meta.porPagina || this.porPagina)));
    }

    // "01/12/2026 a 31/12/2026", "Até 31/12/2026", "A partir de 01/12/2026" ou "Sem prazo".
    validade(cupom) {
      const data = (texto) => texto ? texto.split('-').reverse().join('/') : '';
      if (cupom.inicio && cupom.fim) {
        return data(cupom.inicio) + ' a ' + data(cupom.fim);
      }
      if (cupom.fim) {
        return 'Até ' + data(cupom.fim);
      }
      if (cupom.inicio) {
        return 'A partir de ' + data(cupom.inicio);
      }
      return 'Sem prazo';
    }

    // Abre o modal vazio para cadastrar um registro novo.
    novo() {
      this.cupomAberto = null;
      this.modalAberto = true;
    }

    // Edita o próprio registro da linha (o modal recebe uma cópia nova a cada abertura).
    editar(cupom) {
      this.cupomAberto = Object.assign({}, cupom);
      this.modalAberto = true;
    }

    // Fecha o modal do cupom.
    fechar() {
      this.modalAberto = false;
    }

    // Em erro o toast avisa e o modal continua aberto.
    salvar(cupom) {
      if (this.salvando) {
        return;
      }
      this.salvando = true;
      this.pedidoService.salvarCupom(cupom)
        .then(() => {
          this.modalAberto = false;
          this.onAviso({ texto: 'Cupom salvo.', tipo: 'sucesso' });
          return this.carregar();
        })
        .catch((resposta) => this.avisarErro(resposta))
        .finally(() => {
          this.salvando = false;
        });
    }

    // A confirmação abre no modal do container; no erro (409: já usado) o toast avisa e a confirmação continua aberta.
    excluir(cupom) {
      this.onConfirmar({
        confirmacao: {
          titulo: 'Excluir cupom',
          mensagem: 'Excluir o cupom "' + cupom.codigo + '"?',
          detalhe: 'Cupom já usado em pedidos não pode ser excluído: desative-o. Esta ação não pode ser desfeita.',
          executar: () => this.pedidoService.removerCupom(cupom)
            .then(() => {
              this.onAviso({ texto: 'Cupom excluído.', tipo: 'sucesso' });
              if (this.cupomUsos && this.cupomUsos.id === cupom.id) {
                this.cupomUsos = null;
              }
              return this.carregar();
            })
            .catch((resposta) => {
              this.avisarErro(resposta);
              return this.$q.reject(resposta);
            })
        }
      });
    }

    // Usos (resgates) do cupom: tabela própria, paginada e buscada no servidor.
    verUsos(cupom) {
      this.cupomUsos = cupom;
      this.usos = Object.assign({}, this.usos, { filtro: { termo: '' }, ordem: null, pagina: 1, totalPaginas: 1, linhas: [] });
      this.carregarUsos();
    }

    // Fecha o card dos usos do cupom.
    fecharUsos() {
      this.cupomUsos = null;
    }

    // Aplica a busca nos usos e volta para a página 1.
    filtrarUsos(filtro) {
      this.usos = Object.assign({}, this.usos, { filtro: filtro, pagina: 1 });
      this.carregarUsos();
    }

    // Alterna a ordem da coluna dos usos e volta para a página 1.
    ordenarUsos(campo) {
      this.usos = Object.assign({}, this.usos, { ordem: this.estoqueService.alternarOrdem(this.usos.ordem, campo), pagina: 1 });
      this.carregarUsos();
    }

    // Vai para a página pedida dos usos.
    irParaPaginaUsos(pagina) {
      this.usos = Object.assign({}, this.usos, { pagina: pagina });
      this.carregarUsos();
    }

    // Carrega os usos do cupom aberto; só a última consulta vale e página além do fim pede a última.
    carregarUsos() {
      const numero = ++this.usos.requisicao;
      const id = this.cupomUsos.id;
      this.usos.carregando = true;
      return this.pedidoService.listarResgates(id, this.montarParams(this.usos.filtro, this.usos.ordem, this.usos.pagina)).then((resultado) => {
        if (numero !== this.usos.requisicao) {
          return null;
        }
        const totalPaginas = this.calcularTotalPaginas(resultado.meta);
        if (this.usos.pagina > totalPaginas) {
          this.usos.pagina = totalPaginas;
          return this.carregarUsos();
        }
        this.usos = Object.assign({}, this.usos, {
          linhas: resultado.itens.map((r) => Object.assign({}, r, {
            data: this.pedidoService.formatarData(r.criadoEm, true),
            classePedido: this.pedidoService.classeSituacao(r.pedidoSituacao)
          })),
          totalPaginas: totalPaginas,
          carregando: false
        });
        return null;
      }).catch((resposta) => {
        if (numero !== this.usos.requisicao) {
          return;
        }
        this.usos.carregando = false;
        this.avisarErro(resposta);
      });
    }

    // Pede ao container para abrir o pedido do resgate.
    abrirPedido(resgate) {
      this.onAbrirPedido({ id: resgate.idPedido });
    }

    // Mostra o erro da API no toast, menos o 401 (a sessão expirada já leva ao login).
    avisarErro(resposta) {
      if (!resposta || resposta.status !== 401) {
        this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
      }
    }

  }

  angular
    .module('luci.secao-cupons')
    .controller('SecaoCuponsController', SecaoCuponsController);
})();
