(() => {
  'use strict';

  // <app-modal-atributos tipo="tamanhos|modelagens|cores" aberto itens on-fechar on-salvar="fn(tipo, item)" on-remover="fn(tipo, item)" on-concluir="fn(tipo)" on-aviso>:
  // cadastro de um tipo de opção de produto. As mudanças ficam num rascunho e só vão à API no "Salvar" do rodapé.

  const TIPOS = {
    tamanhos: {
      titulo: 'Gerenciar tamanhos',
      descricao: 'Tamanhos disponíveis nos produtos e nas variações de estoque.',
      placeholder: 'Novo tamanho (ex.: PP)',
      rotulo: 'tamanho',
      vazio: 'Nenhum tamanho cadastrado.',
      maximo: 6
    },
    modelagens: {
      titulo: 'Gerenciar modelagens',
      descricao: 'Tipo de corte da camisa, como Oversize, T-shirt, Slim ou Regular.',
      placeholder: 'Nova modelagem (ex.: Oversize)',
      rotulo: 'modelagem',
      vazio: 'Nenhuma modelagem cadastrada.',
      maximo: 30
    },
    cores: {
      titulo: 'Gerenciar cores',
      descricao: 'Cores usadas na vitrine e no estoque.',
      placeholder: 'Nome da cor (ex.: Azul-marinho)',
      rotulo: 'cor',
      vazio: 'Nenhuma cor cadastrada.',
      maximo: 30
    }
  };

  angular
    .module('luci.modal-atributos', ['luci.core', 'luci.modal'])
    .component('appModalAtributos', {
      templateUrl: '/public/components/modal-atributos/modal-atributos.html',
      bindings: {
        tipo: '@',
        aberto: '<',
        itens: '<',
        onFechar: '&',
        onSalvar: '&',
        onRemover: '&',
        onConcluir: '&',
        onAviso: '&'
      },
      controller: 'ModalAtributosController'
    });

  class ModalAtributosController {

    static get $inject() {
      return ['$q', 'LojaService'];
    }

    constructor($q, LojaService) {
      this.$q = $q;
      this.lojaService = LojaService;
      this.itens = [];
      this.salvando = false;
      this.iniciarRascunho();
    }

    $onInit() {
      this.config = TIPOS[this.tipo] || TIPOS.tamanhos;
    }

    // Cada abertura parte da lista do servidor; o que for feito antes do "Salvar" é descartado ao fechar.
    $onChanges(mudancas) {
      if (mudancas.aberto && this.aberto) {
        this.iniciarRascunho();
      }
    }

    iniciarRascunho() {
      this.rascunho = (this.itens || []).map((item) => this.montarItem(item, item.id));
      this.originais = {};
      this.rascunho.forEach((item) => {
        this.originais[item.id] = item;
      });
      this.removidos = [];
      this.limparNovo();
      this.cancelarEdicao();
    }

    // Nova cor começa na cor principal do site; o admin escolhe qualquer outra no seletor.
    corInicial() {
      return this.lojaService.corAtual();
    }

    limparNovo() {
      this.novo = { nome: '', hex: this.corInicial() };
    }

    aoFechar() {
      this.cancelarEdicao();
      this.onFechar();
    }

    // Só a cor guarda o hex.
    montarItem(dados, id) {
      const item = { id: id || null, nome: (dados.nome || '').trim() };
      if (this.tipo === 'cores') {
        item.hex = (dados.hex || this.corInicial()).toLowerCase();
      }
      return item;
    }

    isNomeRepetido(nome, indiceIgnorado) {
      const procurado = nome.toLowerCase();
      return this.rascunho.some((item, indice) => indice !== indiceIgnorado && item.nome.toLowerCase() === procurado);
    }

    validar(item, indiceIgnorado) {
      if (!item.nome) {
        return false;
      }
      if (this.isNomeRepetido(item.nome, indiceIgnorado)) {
        this.onAviso({ tipo: 'erro', texto: 'Já existe ' + this.config.rotulo + ' com esse nome.' });
        return false;
      }
      return true;
    }

    adicionar() {
      const item = this.montarItem(this.novo);
      if (!this.validar(item, -1)) {
        return;
      }
      this.rascunho = this.rascunho.concat([item]);
      this.limparNovo();
    }

    iniciarEdicao(indice) {
      const item = this.rascunho[indice];
      this.emEdicao = indice;
      this.editado = { nome: item.nome, hex: item.hex || this.corInicial() };
    }

    salvarEdicao(indice) {
      const item = this.montarItem(this.editado, this.rascunho[indice].id);
      if (!this.validar(item, indice)) {
        return;
      }
      this.rascunho = this.rascunho.map((atual, i) => (i === indice ? item : atual));
      this.cancelarEdicao();
    }

    cancelarEdicao() {
      this.emEdicao = null;
      this.editado = { nome: '', hex: this.corInicial() };
    }

    remover(indice) {
      const item = this.rascunho[indice];
      if (item.id) {
        this.removidos = this.removidos.concat([item]);
      }
      this.rascunho = this.rascunho.filter((atual, i) => i !== indice);
      this.cancelarEdicao();
    }

    isItemAlterado(item) {
      const original = this.originais[item.id];
      if (!item.id || !original) {
        return true;
      }
      return item.nome !== original.nome || item.hex !== original.hex;
    }

    isAlterado() {
      return this.removidos.length > 0 || this.rascunho.some((item) => this.isItemAlterado(item));
    }

    // Exclusões primeiro (liberam nomes), depois alterações e inclusões, uma requisição por vez.
    // Cada sucesso atualiza o rascunho: se uma falhar, o próximo "Salvar" reenvia só o que faltou.
    salvar() {
      if (this.salvando || !this.isAlterado()) {
        return;
      }
      this.cancelarEdicao();
      const alterados = this.rascunho.filter((item) => item.id && this.isItemAlterado(item));
      const novos = this.rascunho.filter((item) => !item.id);
      let fila = this.$q.when();
      this.removidos.forEach((item) => {
        fila = fila.then(() => this.$q.when(this.onRemover({ tipo: this.tipo, item: item })).then(() => {
          this.removidos = this.removidos.filter((atual) => atual !== item);
        }));
      });
      alterados.concat(novos).forEach((item) => {
        fila = fila.then(() => this.$q.when(this.onSalvar({ tipo: this.tipo, item: item })).then((salvo) => {
          const gravado = this.montarItem(item, item.id || (salvo && salvo.id));
          this.originais[gravado.id] = gravado;
          this.rascunho = this.rascunho.map((atual) => (atual === item ? gravado : atual));
        }));
      });
      this.salvando = true;
      fila.then(() => this.onConcluir({ tipo: this.tipo }))
        .catch(angular.noop)
        .finally(() => {
          this.salvando = false;
        });
    }

  }

  angular
    .module('luci.modal-atributos')
    .controller('ModalAtributosController', ModalAtributosController);
})();
