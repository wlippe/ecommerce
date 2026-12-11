(() => {
  'use strict';

  // Carrinho do visitante: o servidor guarda os itens (cookie LUCICARRINHO) e recalcula preço e estoque a cada resposta.
  // Toda chamada devolve a lista atualizada de itens; o total aqui é só para exibição.
  const CHAVE_CUPOM = 'luci.carrinho.cupom';
  class CarrinhoService {

    // Dependências injetadas pelo AngularJS.
    static get $inject() {
      return ['$window', 'ApiService', 'LOJA'];
    }

    // Guarda o $window, o ApiService e a constante LOJA.
    constructor($window, ApiService, LOJA) {
      this.$window = $window;
      this.api = ApiService;
      this.loja = LOJA;
    }

    // Sem cookie, o servidor responde lista vazia sem criar cookie nem sessão.
    listar() {
      return this.api.getCompleto('/api/carrinho').then((corpo) => this.montar(corpo));
    }

    // Soma a quantidade da variação ao carrinho; devolve a lista atualizada.
    adicionar(idVariacao, quantidade) {
      return this.api.postCompleto('/api/carrinho/adicionar', { id_variacao: idVariacao, quantidade: quantidade }).then((corpo) => this.montar(corpo));
    }

    // Define a quantidade do item; devolve a lista atualizada.
    alterar(item, quantidade) {
      return this.api.postCompleto('/api/carrinho/alterar', { id_variacao: item.idVariacao, quantidade: quantidade }).then((corpo) => this.montar(corpo));
    }

    // Tira o item do carrinho; devolve a lista atualizada.
    remover(item) {
      return this.api.postCompleto('/api/carrinho/remover', { id_variacao: item.idVariacao }).then((corpo) => this.montar(corpo));
    }

    // A lista de itens leva, na propriedade `promocoes`, o resumo das promoções automáticas calculado pelo servidor (E53):
    // {promocoes: [{nome, tipo, desconto, freteGratis}], desconto, freteGratis}; sem promoção vigente, tudo zerado.
    montar(corpo) {
      const itens = (corpo && corpo.data) || [];
      itens.promocoes = (corpo && corpo.meta && corpo.meta.promocoes) ? corpo.meta : { promocoes: [], desconto: 0, freteGratis: false };
      return itens;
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

    // Cupom (E52, bloco isolado): o código escolhido fica só neste navegador até o pedido; o servidor devolve a prévia do
    // desconto sobre o carrinho atual (422 em "cupom" com o motivo) e confere tudo de novo ao criar o pedido.
    validarCupom(codigo) {
      return this.api.post('/api/cupons/validar', { codigo: codigo });
    }

    // F03: com os cupons desligados o código lembrado é ignorado e apagado.
    lerCupom() {
      if (!this.loja.temFuncionalidade('cupons')) {
        this.esquecerCupom();
        return null;
      }
      try {
        const codigo = this.$window.localStorage.getItem(CHAVE_CUPOM);
        return /^[A-Z0-9-]{3,30}$/.test(codigo || '') ? codigo : null;
      } catch (erro) {
        return null;
      }
    }

    // Lembra o código do cupom neste navegador (sem localStorage, ignora).
    guardarCupom(codigo) {
      try {
        this.$window.localStorage.setItem(CHAVE_CUPOM, codigo);
      } catch (erro) {
        // Sem localStorage o cupom só não fica lembrado entre as telas.
      }
    }

    // Apaga o cupom lembrado neste navegador.
    esquecerCupom() {
      try {
        this.$window.localStorage.removeItem(CHAVE_CUPOM);
      } catch (erro) {
        // Sem localStorage não há o que apagar.
      }
    }

    // Totais da tela em centavos, na mesma ordem do servidor (ModelPedido::calcularTotais): preço promocional do produto, promoção
    // automática (E53; vem do servidor em `promocoes`), cupom (D27: a prévia diz se o cupom substitui as promoções, e então os
    // produtos voltam ao preço normal), desconto do meio (% sobre o subtotal já com promoção e cupom, metade para cima) e frete
    // (zero no frete grátis da promoção ou do cupom). Valores em reais; só exibição.
    calcularTotais(subtotalNormal, subtotal, previa, frete, percentualMeio, promocoes) {
      const centavos = (valor) => Math.round((valor || 0) * 100);
      const normal = centavos(subtotalNormal);
      let cobrado = centavos(subtotal);
      let promocao = promocoes ? centavos(promocoes.desconto) : 0;
      if (previa && previa.substituiPromocao) {
        cobrado = normal;
        promocao = 0;
      }
      const cupom = previa ? centavos(previa.desconto) : 0;
      const base = cobrado - promocao - cupom;
      const meio = Math.floor((base * Math.round((percentualMeio || 0) * 100) + 5000) / 10000);
      const freteCentavos = (previa && previa.freteGratis) || (promocoes && promocoes.freteGratis) ? 0 : centavos(frete);
      return {
        subtotalNormal: normal / 100,
        descontos: (normal - cobrado) / 100,
        subtotal: cobrado / 100,
        promocao: promocao / 100,
        cupom: cupom / 100,
        descontoPagamento: meio / 100,
        frete: freteCentavos / 100,
        total: (base - meio + freteCentavos) / 100
      };
    }

  }

  angular
    .module('luci.core')
    .service('CarrinhoService', CarrinhoService);
})();
