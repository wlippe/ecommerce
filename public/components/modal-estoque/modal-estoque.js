(() => {
  'use strict';

  // <app-modal-estoque aberto variacao produtos tamanhos cores on-fechar on-registrar="fn(dados)" on-aviso="fn(texto, tipo)">: modal de movimentação de
  // estoque (entrada, saída ou ajuste); com variacao edita a variação aberta, sem ela cria. Registrar devolve a promessa do container.

  const TIPO_AJUSTE = 'Ajuste de inventário';

  angular
    .module('luci.modal-estoque', ['luci.modal'])
    .component('appModalEstoque', {
      templateUrl: '/public/components/modal-estoque/modal-estoque.html',
      bindings: {
        aberto: '<',
        variacao: '<',
        produtos: '<',
        tamanhos: '<',
        cores: '<',
        onFechar: '&',
        onRegistrar: '&',
        onAviso: '&'
      },
      controller: 'ModalEstoqueController'
    });

  class ModalEstoqueController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$q'];
    }

    // Começa com a lista de tipos de movimentação e o formulário em branco.
    constructor($q) {
      this.$q = $q;
      this.tipos = ['Entrada', 'Saída', TIPO_AJUSTE];
      this.salvando = false;
      this.form = {};
      this.reiniciar();
    }

    // Abre o ajuste de uma variação ou reajusta cor e tamanho quando as listas chegam.
    $onChanges(mudancas) {
      if (mudancas.variacao && this.variacao) {
        this.preencher(this.variacao);
      }
      if (mudancas.cores || mudancas.tamanhos || mudancas.produtos) {
        this.ajustarPadroes();
      }
    }

    // Ajuste de inventário da variação, partindo da quantidade atual. Com o id, trocar produto, cor ou tamanho
    // corrige a própria variação em vez de criar outra.
    preencher(variacao) {
      this.form = Object.assign(this.novoForm(), {
        idVariacao: variacao.id,
        produto: variacao.idProduto,
        cor: variacao.cor,
        tamanho: variacao.tamanho,
        tipo: TIPO_AJUSTE,
        quantidade: variacao.quantidade
      });
      this.atualizarGrade();
    }

    // Ajuste pode zerar o estoque; entrada e saída precisam de pelo menos 1.
    quantidadeMinima() {
      return this.form.tipo === TIPO_AJUSTE ? 0 : 1;
    }

    // Formulário de uma entrada nova, com quantidade 1.
    novoForm() {
      return {
        idVariacao: null,
        produto: null,
        cor: null,
        tamanho: null,
        tipo: this.tipos[0],
        quantidade: 1,
        referencia: '',
        observacoes: ''
      };
    }

    // Só os tamanhos da grade do produto escolhido; sem produto, todos os cadastrados.
    atualizarGrade() {
      const produto = (this.produtos || []).find((item) => item.id === this.form.produto);
      this.tamanhosGrade = (this.tamanhos || []).map((tamanho) => tamanho.nome);
      if (produto) {
        this.tamanhosGrade = produto.tamanhos || [];
      }
    }

    // Ao trocar o produto, refaz a grade de tamanhos e as opções padrão.
    aoTrocarProduto() {
      this.ajustarPadroes();
    }

    // Mantém cor e tamanho dentro das opções válidas, usando a primeira de cada lista se a atual não existir.
    ajustarPadroes() {
      this.atualizarGrade();
      const cores = (this.cores || []).map((cor) => cor.nome);
      const tamanhos = this.tamanhosGrade;
      if (cores.indexOf(this.form.cor) === -1) {
        this.form.cor = cores[0] || null;
      }
      if (tamanhos.indexOf(this.form.tamanho) === -1) {
        this.form.tamanho = tamanhos[0] || null;
      }
    }

    // Volta o formulário ao estado em branco.
    reiniciar() {
      this.form = this.novoForm();
      this.ajustarPadroes();
    }

    // Limpa o formulário e avisa o container que o modal fechou.
    aoFechar() {
      this.reiniciar();
      this.onFechar();
    }

    // Confere a quantidade mínima e pede ao container que registre a movimentação.
    enviar() {
      if (this.salvando) {
        return;
      }
      const minima = this.quantidadeMinima();
      if (this.form.quantidade === null || this.form.quantidade < minima) {
        this.onAviso({ tipo: 'erro', texto: 'Informe uma quantidade de pelo menos ' + minima + '.' });
        return;
      }
      this.salvando = true;
      this.$q.when(this.onRegistrar({ movimentacao: angular.copy(this.form) }))
        .catch(angular.noop)
        .finally(() => {
          this.salvando = false;
        });
    }

  }

  angular
    .module('luci.modal-estoque')
    .controller('ModalEstoqueController', ModalEstoqueController);
})();
