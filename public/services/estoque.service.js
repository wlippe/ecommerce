(() => {
  'use strict';

  const LIMITE_ESTOQUE_BAIXO = 5;

  // Estoque do painel: variações, movimentações, situação (Disponível / Estoque baixo / Sem estoque) e busca, ordenação
  // e paginação das tabelas.
  class EstoqueService {

    // Dependências injetadas pelo AngularJS.
    static get $inject() {
      return ['ApiService'];
    }

    // Guarda o ApiService.
    constructor(ApiService) {
      this.api = ApiService;
    }

    // Variações do estoque, já com a situação (Disponível, baixo, sem estoque).
    listar() {
      return this.api.get('/api/estoque').then((lista) => this.comSituacao(lista || [], 'quantidade'));
    }

    // Registra a movimentação (entrada, saída ou ajuste) de uma variação.
    movimentar(movimentacao) {
      return this.api.post('/api/estoque/movimentar', {
        id_variacao: movimentacao.idVariacao,
        id_produto: movimentacao.produto,
        cor: movimentacao.cor,
        tamanho: movimentacao.tamanho,
        tipo: movimentacao.tipo,
        quantidade: movimentacao.quantidade,
        referencia: movimentacao.referencia,
        observacoes: movimentacao.observacoes
      });
    }

    // Exclui a variação (linha do estoque) e o histórico de movimentações dela.
    remover(variacao) {
      return this.api.post('/api/estoque/remover', { id: variacao.id });
    }

    // Situação do estoque pela quantidade.
    situacao(quantidade) {
      if (quantidade <= 0) {
        return { tipo: 'out', texto: 'Sem estoque' };
      }
      if (quantidade <= LIMITE_ESTOQUE_BAIXO) {
        return { tipo: 'low', texto: 'Estoque baixo' };
      }
      return { tipo: 'ok', texto: 'Disponível' };
    }

    // campo: 'estoqueTotal' nos produtos, 'quantidade' nas variações.
    comSituacao(lista, campo) {
      return lista.map((item) => Object.assign({}, item, { situacao: this.situacao(item[campo]) }));
    }

    // Texto em minúsculas para comparar.
    normalizar(texto) {
      return String(texto).toLocaleLowerCase('pt-BR');
    }

    // campoNome: 'nome' nos produtos, 'nomeProduto' nas variações.
    filtrar(lista, filtro, campoNome = 'nome') {
      const termo = this.normalizar(((filtro && filtro.termo) || '').trim());
      if (!termo) {
        return lista;
      }
      return lista.filter((item) => this.normalizar(item[campoNome]).includes(termo));
    }

    // Cópia ordenada pelo valor que a função devolve: número como número, texto em pt-BR; vazio sempre no fim.
    ordenar(lista, valor, crescente) {
      const fator = crescente ? 1 : -1;
      const vazio = (v) => v === null || v === undefined || v === '';
      return lista.slice().sort((a, b) => {
        const x = valor(a);
        const y = valor(b);
        if (vazio(x) || vazio(y)) {
          return Number(vazio(x)) - Number(vazio(y));
        }
        if (typeof x === 'number' && typeof y === 'number') {
          return (x - y) * fator;
        }
        return String(x).localeCompare(String(y), 'pt-BR', { numeric: true, sensitivity: 'base' }) * fator;
      });
    }

    // Clique no cabeçalho: a mesma coluna inverte a direção; coluna nova começa crescente.
    alternarOrdem(ordem, campo) {
      if (ordem && ordem.campo === campo) {
        return { campo: campo, crescente: !ordem.crescente };
      }
      return { campo: campo, crescente: true };
    }

    // Ícone da seta de ordenação da coluna.
    iconeOrdem(ordem, campo) {
      if (!ordem || ordem.campo !== campo) {
        return 'bi-arrow-down-up';
      }
      return ordem.crescente ? 'bi-caret-up-fill' : 'bi-caret-down-fill';
    }

    // Valor de aria-sort da coluna.
    ariaOrdem(ordem, campo) {
      if (!ordem || ordem.campo !== campo) {
        return 'none';
      }
      return ordem.crescente ? 'ascending' : 'descending';
    }

    // Recorta a página pedida (ajustada ao total) e devolve { itens, pagina, totalPaginas }.
    paginar(lista, pagina, porPagina) {
      const totalPaginas = Math.max(1, Math.ceil(lista.length / porPagina));
      const atual = Math.min(Math.max(1, pagina), totalPaginas);
      const inicio = (atual - 1) * porPagina;
      return { itens: lista.slice(inicio, inicio + porPagina), pagina: atual, totalPaginas: totalPaginas };
    }

  }

  angular
    .module('luci.core')
    .service('EstoqueService', EstoqueService);
})();
