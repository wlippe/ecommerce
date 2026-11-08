(() => {
  'use strict';

  // <app-carrinho>: tela /carrinho. Guarda os itens (sempre os devolvidos pelo servidor), a cotação do frete por CEP e a opção
  // escolhida (só na tela; o pedido cota de novo no servidor), o toast e a confirmação de exclusão.
  const CHAVE_CEP = 'luci.carrinho.cep';
  const MENSAGEM_SEM_OPCAO = 'Nenhuma opção de entrega para este CEP.';
  // Avisos que o checkout manda pela query string ao devolver o cliente ao carrinho.
  const AVISOS = {
    indisponivel: 'Algum item do carrinho mudou de preço ou de estoque. Confira antes de finalizar.'
  };
  angular
    .module('luci.carrinho', ['luci.core', 'luci.toast', 'luci.modal-confirm'])
    .component('appCarrinho', {
      templateUrl: '/public/components/carrinho/carrinho.html',
      controller: 'CarrinhoController'
    });

  class CarrinhoController {

    static get $inject() {
      return ['$window', 'ApiService', 'CarrinhoService', 'FreteService'];
    }

    constructor($window, ApiService, CarrinhoService, FreteService) {
      this.$window = $window;
      this.api = ApiService;
      this.carrinhoService = CarrinhoService;
      this.freteService = FreteService;

      this.itens = [];
      this.quantidade = 0;
      // Totais em reais, somados em centavos: subtotal cobrado, sem desconto e a diferença (descontos).
      this.subtotal = 0;
      this.subtotalNormal = 0;
      this.descontos = 0;
      this.total = 0;
      // Cotação: opcoes (ModelCotacao[]), escolhida (codigo) e frete (a opção escolhida ou null).
      this.cep = this.lerCep();
      this.cotando = false;
      this.opcoes = [];
      this.escolhida = null;
      this.frete = null;
      this.recalcular = false;
      this.temIndisponivel = false;
      // O pedido leva o carrinho inteiro: só finaliza com itens e todos disponíveis.
      this.podeFinalizar = false;
      this.carregando = true;
      this.salvando = false;
      this.notificacao = null;
      this.confirmarAberto = false;
      // Pedido de confirmação aberto no <app-modal-confirm>: {titulo, mensagem, detalhe, executar()}.
      this.confirmacao = null;
    }

    $onInit() {
      const aviso = new URLSearchParams(this.$window.location.search).get('aviso');
      if (AVISOS[aviso]) {
        this.avisar(AVISOS[aviso], 'erro');
      }
      this.carrinhoService.listar()
        .then((itens) => this.definirItens(itens))
        .catch((resposta) => this.avisar(this.api.mensagemErro(resposta), 'erro'))
        .finally(() => {
          this.carregando = false;
        });
    }

    // O CEP fica lembrado só neste navegador; sem acesso ao localStorage, começa vazio.
    lerCep() {
      try {
        const cep = this.$window.localStorage.getItem(CHAVE_CEP);
        return /^\d{8}$/.test(cep || '') ? cep : null;
      } catch (erro) {
        return null;
      }
    }

    guardarCep(cep) {
      try {
        this.$window.localStorage.setItem(CHAVE_CEP, cep);
      } catch (erro) {
        // Sem localStorage (navegação privada): o CEP só não é lembrado.
      }
    }

    // O servidor lê os itens do carrinho pelo cookie; a tela só manda o CEP.
    calcular() {
      if (this.cotando) {
        return;
      }
      if (!this.cep || this.cep.length !== 8) {
        this.avisar('Informe um CEP válido, com 8 números.', 'erro');
        return;
      }
      this.cotando = true;
      this.freteService.cotar(this.cep)
        .then((resultado) => {
          this.definirOpcoes(resultado.opcoes);
          this.guardarCep(this.cep);
          if (resultado.aviso) {
            this.avisar(resultado.aviso + (this.opcoes.length ? ' A retirada na loja continua disponível.' : ''), 'erro');
          } else if (!this.opcoes.length) {
            this.avisar(MENSAGEM_SEM_OPCAO, 'erro');
          }
        })
        .catch((resposta) => {
          this.definirOpcoes([]);
          this.avisar(this.api.mensagemErro(resposta), 'erro');
        })
        .finally(() => {
          this.cotando = false;
        });
    }

    definirOpcoes(opcoes) {
      this.opcoes = opcoes;
      this.escolhida = null;
      this.recalcular = false;
      this.calcularTotal();
    }

    // Mudou o carrinho: a cotação antiga não vale mais (peso e valor mudaram).
    limparCotacao() {
      if (this.opcoes.length) {
        this.recalcular = true;
      }
      this.opcoes = [];
      this.escolhida = null;
      this.calcularTotal();
    }

    calcularTotal() {
      this.frete = this.opcoes.find((opcao) => opcao.codigo === this.escolhida) || null;
      const valorFrete = this.frete ? this.frete.valor : 0;
      this.total = this.freteService.somar([this.subtotal, valorFrete]);
    }

    rotuloPrazo(prazo) {
      return this.freteService.rotuloPrazo(prazo);
    }

    definirItens(itens) {
      this.itens = itens;
      this.quantidade = this.carrinhoService.contar(itens);
      this.subtotal = this.carrinhoService.somar(itens, 'subtotal');
      this.subtotalNormal = this.carrinhoService.somar(itens, 'subtotalNormal');
      this.descontos = this.carrinhoService.somar(itens, 'economia');
      this.temIndisponivel = itens.some((item) => !item.disponivel);
      this.podeFinalizar = itens.length > 0 && !this.temIndisponivel;
      this.calcularTotal();
    }

    // Depois de alterar ou excluir: atualiza os itens e pede uma nova cotação.
    atualizarItens(itens) {
      this.definirItens(itens);
      this.limparCotacao();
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
        .then((itens) => this.atualizarItens(itens))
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
          this.atualizarItens(itens);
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
