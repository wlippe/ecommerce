(() => {
  'use strict';

  // <app-carrinho>: tela /carrinho. Guarda os itens (sempre os devolvidos pelo servidor), o toast e a confirmação de exclusão.
  angular
    .module('luci.carrinho', ['luci.core', 'luci.toast', 'luci.modal-confirm'])
    .component('appCarrinho', {
      templateUrl: '/public/components/carrinho/carrinho.html',
      controller: 'CarrinhoController'
    });

  class CarrinhoController {

    static get $inject() {
      return ['ApiService', 'CarrinhoService'];
    }

    constructor(ApiService, CarrinhoService) {
      this.api = ApiService;
      this.carrinhoService = CarrinhoService;

      this.itens = [];
      this.quantidade = 0;
      this.total = 0;
      this.temIndisponivel = false;
      this.carregando = true;
      this.salvando = false;
      this.notificacao = null;
      this.confirmarAberto = false;
      // Pedido de confirmação aberto no <app-modal-confirm>: {titulo, mensagem, detalhe, executar()}.
      this.confirmacao = null;
    }

    $onInit() {
      this.carrinhoService.listar()
        .then((itens) => this.definirItens(itens))
        .catch((resposta) => this.avisar(this.api.mensagemErro(resposta), 'erro'))
        .finally(() => {
          this.carregando = false;
        });
    }

    definirItens(itens) {
      this.itens = itens;
      this.quantidade = this.carrinhoService.contar(itens);
      this.total = this.carrinhoService.total(itens);
      this.temIndisponivel = itens.some((item) => !item.disponivel);
    }

    // tipo: 'sucesso' ou 'erro' (cor do toast).
    avisar(texto, tipo) {
      this.notificacao = { tipo: tipo || 'erro', texto: texto };
    }

    avisoItem(item) {
      if (item.estoque <= 0) {
        return 'Indisponível no momento. Exclua o item para continuar.';
      }
      if (item.estoque === 1) {
        return 'Só resta 1 unidade. Diminua a quantidade.';
      }
      return 'Só restam ' + item.estoque + ' unidades. Diminua a quantidade.';
    }

    // Acima do estoque, diminuir já leva direto ao máximo disponível.
    diminuir(item) {
      let quantidade = item.quantidade - 1;
      if (item.estoque > 0 && quantidade > item.estoque) {
        quantidade = item.estoque;
      }
      this.alterar(item, quantidade);
    }

    aumentar(item) {
      this.alterar(item, item.quantidade + 1);
    }

    alterar(item, quantidade) {
      if (this.salvando || quantidade < 1) {
        return;
      }
      this.salvando = true;
      this.carrinhoService.alterar(item, quantidade)
        .then((itens) => this.definirItens(itens))
        .catch((resposta) => this.avisar(this.api.mensagemErro(resposta), 'erro'))
        .finally(() => {
          this.salvando = false;
        });
    }

    excluir(item) {
      this.confirmacao = {
        titulo: 'Excluir item',
        mensagem: 'Excluir "' + item.nome + '" do carrinho?',
        detalhe: 'Cor ' + item.cor.nome + ', tamanho ' + item.tamanho + ', ' + item.quantidade + ' un.',
        executar: () => this.carrinhoService.remover(item).then((itens) => {
          this.definirItens(itens);
          this.avisar('Item excluído do carrinho.', 'sucesso');
        })
      };
      this.confirmarAberto = true;
    }

    // No sucesso fecha o modal; no erro o toast avisa e o modal continua aberto.
    confirmar() {
      if (!this.confirmacao) {
        return null;
      }
      return this.confirmacao.executar()
        .then(() => {
          this.confirmarAberto = false;
        })
        .catch((resposta) => {
          this.avisar(this.api.mensagemErro(resposta), 'erro');
          throw resposta;
        });
    }

    fecharConfirmacao() {
      this.confirmarAberto = false;
      this.confirmacao = null;
    }

  }

  angular
    .module('luci.carrinho')
    .controller('CarrinhoController', CarrinhoController);
})();
