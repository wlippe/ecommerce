(() => {
  'use strict';

  // Carrinho do visitante: o servidor guarda os itens (cookie LUCICARRINHO) e recalcula preço e estoque a cada resposta.
  // Toda chamada devolve a lista atualizada de itens; o total aqui é só para exibição.
  class CarrinhoService {

    static get $inject() {
      return ['ApiService'];
    }

    constructor(ApiService) {
      this.api = ApiService;
    }

    // Sem cookie, o servidor responde lista vazia sem criar cookie nem sessão.
    listar() {
      return this.api.get('/api/carrinho').then((itens) => itens || []);
    }

    adicionar(idVariacao, quantidade) {
      return this.api.post('/api/carrinho/adicionar', { id_variacao: idVariacao, quantidade: quantidade }).then((itens) => itens || []);
    }

    alterar(item, quantidade) {
      return this.api.post('/api/carrinho/alterar', { id_variacao: item.idVariacao, quantidade: quantidade }).then((itens) => itens || []);
    }

    remover(item) {
      return this.api.post('/api/carrinho/remover', { id_variacao: item.idVariacao }).then((itens) => itens || []);
    }

    // Unidades no carrinho (contagem do ícone da navbar).
    contar(itens) {
      return itens.reduce((soma, item) => soma + item.quantidade, 0);
    }

    // Soma um valor em reais dos itens disponíveis ('subtotal', 'subtotalNormal' ou 'economia'), em centavos inteiros
    // para não acumular erro de casas decimais.
    somar(itens, campo) {
      const centavos = itens
        .filter((item) => item.disponivel)
        .reduce((soma, item) => soma + Math.round((item[campo] || 0) * 100), 0);
      return centavos / 100;
    }

  }

  angular
    .module('luci.core')
    .service('CarrinhoService', CarrinhoService);
})();
