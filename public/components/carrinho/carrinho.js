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

    // Serviços injetados no controller.
    static get $inject() {
      return ['$window', 'ApiService', 'CarrinhoService', 'FreteService', 'LOJA'];
    }

    // Começa carregando, sem itens, cupom nem cotação; o CEP lembrado vem do navegador.
    constructor($window, ApiService, CarrinhoService, FreteService, LOJA) {
      this.loja = LOJA;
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
      // Cupom (E52): o código digitado, a prévia do servidor (null sem cupom) e os totais com ele (só exibição).
      this.codigoCupom = '';
      this.cupom = null;
      this.aplicandoCupom = false;
      this.totais = null;
      // Promoções automáticas (E53) calculadas pelo servidor: {promocoes: [{nome, desconto, freteGratis}], desconto, freteGratis}.
      this.promocoes = { promocoes: [], desconto: 0, freteGratis: false };
      this.freteGratisPor = null;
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

    // Mostra o aviso da query string, carrega os itens e confere o cupom lembrado.
    $onInit() {
      const aviso = new URLSearchParams(this.$window.location.search).get('aviso');
      if (AVISOS[aviso]) {
        this.avisar(AVISOS[aviso], 'erro');
      }
      this.carrinhoService.listar()
        .then((itens) => {
          this.definirItens(itens);
          this.revalidarCupom(this.carrinhoService.lerCupom());
        })
        .catch((resposta) => this.avisar(this.api.mensagemErro(resposta), 'erro'))
        .finally(() => {
          this.carregando = false;
        });
    }

    // Cupom (E52, bloco isolado): aplicar pede a prévia ao servidor e guarda o código no navegador; o pedido confere de novo.
    aplicarCupom() {
      const codigo = String(this.codigoCupom || '').trim().toUpperCase();
      if (!codigo) {
        this.avisar('Digite o código do cupom.', 'aviso');
        return;
      }
      this.aplicandoCupom = true;
      this.carrinhoService.validarCupom(codigo)
        .then((previa) => {
          this.definirCupom(previa);
          this.carrinhoService.guardarCupom(previa.codigo);
          this.codigoCupom = '';
          this.avisar('Cupom ' + previa.codigo + ' aplicado.', 'sucesso');
        })
        .catch((resposta) => this.avisar(this.api.mensagemErro(resposta), resposta && resposta.status === 422 ? 'aviso' : 'erro'))
        .finally(() => {
          this.aplicandoCupom = false;
        });
    }

    // Tira o cupom aplicado, inclusive do navegador.
    removerCupom() {
      this.carrinhoService.esquecerCupom();
      this.definirCupom(null);
    }

    // O carrinho mudou (ou a tela abriu com um cupom lembrado): pede a prévia de novo; recusado, o cupom sai com o motivo.
    revalidarCupom(codigo) {
      if (!codigo || !this.itens.length) {
        this.definirCupom(null);
        return;
      }
      this.carrinhoService.validarCupom(codigo)
        .then((previa) => this.definirCupom(previa))
        .catch((resposta) => {
          this.definirCupom(null);
          if (resposta && resposta.status === 422) {
            this.carrinhoService.esquecerCupom();
            this.avisar('Cupom ' + codigo + ' removido: ' + this.api.mensagemErro(resposta), 'aviso');
          }
        });
    }

    // Guarda a prévia do cupom (ou null) e refaz os totais.
    definirCupom(previa) {
      this.cupom = previa;
      this.calcularTotal();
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

    // Lembra o CEP neste navegador.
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

    // Guarda as opções cotadas, sem escolha, e refaz os totais.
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

    // Refaz os totais de exibição com frete, cupom e promoções e define quem dá o frete grátis.
    calcularTotal() {
      this.frete = this.opcoes.find((opcao) => opcao.codigo === this.escolhida) || null;
      const valorFrete = this.frete ? this.frete.valor : 0;
      this.totais = this.carrinhoService.calcularTotais(this.subtotalNormal, this.subtotal, this.cupom, valorFrete, 0, this.promocoes);
      this.total = this.totais.total;
      this.freteGratisPor = null;
      if (this.cupom && this.cupom.freteGratis) {
        this.freteGratisPor = 'cupom';
      } else if (this.promocoes.freteGratis && (!this.frete || this.frete.valor > 0)) {
        this.freteGratisPor = 'promoção';
      }
    }

    // Texto do prazo de entrega em dias úteis.
    rotuloPrazo(prazo) {
      return this.freteService.rotuloPrazo(prazo);
    }

    // Guarda os itens do servidor e recalcula quantidade, subtotais e se pode finalizar.
    definirItens(itens) {
      this.itens = itens;
      this.promocoes = itens.promocoes || this.promocoes;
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
      if (this.cupom) {
        this.revalidarCupom(this.cupom.codigo);
      }
    }

    // tipo: 'sucesso' ou 'erro' (cor do toast).
    avisar(texto, tipo) {
      this.notificacao = { tipo: tipo || 'erro', texto: texto };
    }

    // Orientação para o item sem estoque ou acima dele.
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

    // Soma uma unidade ao item.
    aumentar(item) {
      this.alterar(item, item.quantidade + 1);
    }

    // Grava a nova quantidade do item e atualiza a tela com a resposta do servidor.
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

    // Monta a confirmação de exclusão do item e abre o modal.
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

    // Fecha o modal de confirmação e descarta o pedido.
    fecharConfirmacao() {
      this.confirmarAberto = false;
      this.confirmacao = null;
    }

  }

  angular
    .module('luci.carrinho')
    .controller('CarrinhoController', CarrinhoController);
})();
