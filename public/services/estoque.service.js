(() => {
  'use strict';

  const LIMITE_ESTOQUE_BAIXO = 5;

  // Estoque do painel: variações, movimentações, situação (Disponível / Estoque baixo / Sem estoque) e filtro das tabelas.
  class EstoqueService {

    static get $inject() {
      return ['ApiService'];
    }

    constructor(ApiService) {
      this.api = ApiService;
    }

    listar() {
      return this.api.get('/api/estoque').then((lista) => this.comSituacao(lista || [], 'quantidade'));
    }

    movimentar(movimentacao) {
      return this.api.post('/api/estoque/movimentar', {
        id_produto: movimentacao.produto,
        cor: movimentacao.cor,
        tamanho: movimentacao.tamanho,
        tipo: movimentacao.tipo,
        quantidade: movimentacao.quantidade,
        referencia: movimentacao.referencia,
        observacoes: movimentacao.observacoes
      });
    }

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

    normalizar(texto) {
      return String(texto).toLocaleLowerCase('pt-BR');
    }

    // campoNome: 'nome' nos produtos, 'nomeProduto' nas variações.
    filtrar(lista, filtro, campoNome = 'nome') {
      const termo = this.normalizar(((filtro && filtro.termo) || '').trim());
      const situacao = (filtro && filtro.situacao) || '';
      return lista.filter((item) => {
        return (!termo || this.normalizar(item[campoNome]).includes(termo)) &&
          (!situacao || item.situacao.texto === situacao);
      });
    }

    opcoesSituacaoProdutos() {
      return this.opcoesSituacao('Todos', ['Disponíveis', 'Estoque baixo', 'Sem estoque']);
    }

    opcoesSituacaoEstoque() {
      return this.opcoesSituacao('Todas as situações', ['Disponível', 'Estoque baixo', 'Sem estoque']);
    }

    opcoesSituacao(rotuloTodos, rotulos) {
      return [
        { valor: '', rotulo: rotuloTodos },
        { valor: 'Disponível', rotulo: rotulos[0] },
        { valor: 'Estoque baixo', rotulo: rotulos[1] },
        { valor: 'Sem estoque', rotulo: rotulos[2] }
      ];
    }

  }

  angular
    .module('luci.core')
    .service('EstoqueService', EstoqueService);
})();
