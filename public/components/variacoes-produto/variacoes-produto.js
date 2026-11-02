(() => {
  'use strict';

  angular
    .module('luci.variacoes-produto', [])
    .component('appVariacoesProduto', {
      templateUrl: '/public/components/variacoes-produto/variacoes-produto.html',
      bindings: {
        cores: '<',
        tamanhos: '<',
        modelo: '<'
      },
      controller: 'VariacoesProdutoController'
    });

  class VariacoesProdutoController {

    constructor() {
      this.coresAnteriores = [];
      this.tamanhosAnteriores = [];
      this.celulas = [];
    }

    $onChanges(mudancas) {
      if (!this.modelo) {
        return;
      }
      if (mudancas.modelo) {
        this.iniciar();
      } else if (mudancas.cores || mudancas.tamanhos) {
        this.sincronizar();
      }
    }

    nomesDasCores() {
      return (this.cores || []).map((cor) => cor.nome);
    }

    nomesDosTamanhos() {
      return (this.tamanhos || []).map((tamanho) => tamanho.nome);
    }

    iniciar() {
      this.coresAnteriores = this.nomesDasCores();
      this.tamanhosAnteriores = this.nomesDosTamanhos();
      this.modelo.cores = this.coresAnteriores.slice();
      this.modelo.tamanhos = this.tamanhosAnteriores.slice();
      this.modelo.estoque = {};
      this.montar();
    }

    sincronizar() {
      const cores = this.nomesDasCores();
      const tamanhos = this.nomesDosTamanhos();
      const coresMarcadas = this.modelo.cores;
      const tamanhosMarcados = this.modelo.tamanhos;

      this.modelo.cores = cores.filter((nome) => {
        return coresMarcadas.indexOf(nome) > -1 || this.coresAnteriores.indexOf(nome) === -1;
      });
      this.modelo.tamanhos = tamanhos.filter((tamanho) => {
        return tamanhosMarcados.indexOf(tamanho) > -1 || this.tamanhosAnteriores.indexOf(tamanho) === -1;
      });
      this.coresAnteriores = cores;
      this.tamanhosAnteriores = tamanhos;
      this.montar();
    }

    montar() {
      this.celulas = [];
      this.nomesDasCores().forEach((cor) => {
        if (this.modelo.cores.indexOf(cor) === -1) {
          return;
        }
        this.nomesDosTamanhos().forEach((tamanho) => {
          if (this.modelo.tamanhos.indexOf(tamanho) === -1) {
            return;
          }
          const chave = cor + '|' + tamanho;
          if (this.modelo.estoque[chave] === undefined) {
            this.modelo.estoque[chave] = 0;
          }
          this.celulas.push({ chave: chave, cor: cor, tamanho: tamanho });
        });
      });
    }

    corMarcada(nome) {
      return !!this.modelo && !!this.modelo.cores && this.modelo.cores.indexOf(nome) > -1;
    }

    tamanhoMarcado(tamanho) {
      return !!this.modelo && !!this.modelo.tamanhos && this.modelo.tamanhos.indexOf(tamanho) > -1;
    }

    alternarCor(nome) {
      const estava = this.corMarcada(nome);
      this.modelo.cores = this.nomesDasCores().filter((cor) => {
        if (cor === nome) {
          return !estava;
        }
        return this.modelo.cores.indexOf(cor) > -1;
      });
      this.montar();
    }

    alternarTamanho(tamanho) {
      const estava = this.tamanhoMarcado(tamanho);
      this.modelo.tamanhos = this.nomesDosTamanhos().filter((item) => {
        if (item === tamanho) {
          return !estava;
        }
        return this.modelo.tamanhos.indexOf(item) > -1;
      });
      this.montar();
    }

  }

  angular
    .module('luci.variacoes-produto')
    .controller('VariacoesProdutoController', VariacoesProdutoController);
})();
