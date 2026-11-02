// <app-variacoes-produto cores="[{name, hex}]" tamanhos="['P', ...]" modelo="obj">
// Escolha das cores e tamanhos do produto + estoque inicial de cada combinação.
//
// `modelo` é um objeto do pai que este componente PREENCHE e altera no lugar:
//   modelo.cores     -> nomes das cores marcadas
//   modelo.tamanhos  -> tamanhos marcados
//   modelo.estoque   -> { 'Cor|Tamanho': quantidade }
// Para reiniciar (tudo marcado, estoque zerado), o pai passa um objeto novo (ex.: {}).
//
// Quando as cores/tamanhos cadastrados mudam, o que já estava marcado continua marcado,
// e as opções novas entram marcadas.
(function () {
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
      controller: VariacoesProdutoController
    });

  function VariacoesProdutoController() {
    var ctrl = this;
    var coresAnteriores = [];
    var tamanhosAnteriores = [];

    ctrl.celulas = [];

    ctrl.$onChanges = function (mudancas) {
      if (!ctrl.modelo) { return; }
      if (mudancas.modelo) {
        iniciar();
      } else if (mudancas.cores || mudancas.tamanhos) {
        sincronizar();
      }
    };

    function nomesDasCores() {
      return (ctrl.cores || []).map(function (c) { return c.name; });
    }

    function iniciar() {
      coresAnteriores = nomesDasCores();
      tamanhosAnteriores = (ctrl.tamanhos || []).slice();
      ctrl.modelo.cores = coresAnteriores.slice();
      ctrl.modelo.tamanhos = tamanhosAnteriores.slice();
      ctrl.modelo.estoque = {};
      montar();
    }

    function sincronizar() {
      var cores = nomesDasCores();
      var tamanhos = (ctrl.tamanhos || []).slice();
      var marcadasCores = ctrl.modelo.cores;
      var marcadosTamanhos = ctrl.modelo.tamanhos;

      ctrl.modelo.cores = cores.filter(function (nome) {
        return marcadasCores.indexOf(nome) > -1 || coresAnteriores.indexOf(nome) === -1;
      });
      ctrl.modelo.tamanhos = tamanhos.filter(function (tam) {
        return marcadosTamanhos.indexOf(tam) > -1 || tamanhosAnteriores.indexOf(tam) === -1;
      });
      coresAnteriores = cores;
      tamanhosAnteriores = tamanhos;
      montar();
    }

    // Uma célula de estoque para cada combinação cor x tamanho marcada.
    function montar() {
      ctrl.celulas = [];
      nomesDasCores().forEach(function (cor) {
        if (ctrl.modelo.cores.indexOf(cor) === -1) { return; }
        (ctrl.tamanhos || []).forEach(function (tamanho) {
          if (ctrl.modelo.tamanhos.indexOf(tamanho) === -1) { return; }
          var chave = cor + '|' + tamanho;
          if (ctrl.modelo.estoque[chave] === undefined) { ctrl.modelo.estoque[chave] = 0; }
          ctrl.celulas.push({ chave: chave, cor: cor, tamanho: tamanho });
        });
      });
    }

    ctrl.corMarcada = function (nome) {
      return !!ctrl.modelo && !!ctrl.modelo.cores && ctrl.modelo.cores.indexOf(nome) > -1;
    };

    ctrl.tamanhoMarcado = function (tamanho) {
      return !!ctrl.modelo && !!ctrl.modelo.tamanhos && ctrl.modelo.tamanhos.indexOf(tamanho) > -1;
    };

    ctrl.alternarCor = function (nome) {
      var estava = ctrl.corMarcada(nome);
      ctrl.modelo.cores = nomesDasCores().filter(function (n) {
        return n === nome ? !estava : ctrl.modelo.cores.indexOf(n) > -1;
      });
      montar();
    };

    ctrl.alternarTamanho = function (tamanho) {
      var estava = ctrl.tamanhoMarcado(tamanho);
      ctrl.modelo.tamanhos = (ctrl.tamanhos || []).filter(function (t) {
        return t === tamanho ? !estava : ctrl.modelo.tamanhos.indexOf(t) > -1;
      });
      montar();
    };
  }
})();
