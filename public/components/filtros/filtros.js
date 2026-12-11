(() => {
  'use strict';

  // <app-filtros exibir="{tamanho, modelagem, categoria, cor, ordem, preco}" tamanhos modelagens categorias cores="[{nome, hex}]" filtros ordens="[{valor, rotulo}]"
  //   faixa-preco="{min, max}" ativos on-tamanho on-modelagem on-categoria on-cor on-ordem(ordem) on-preco(max) on-limpar>: barra de filtros do catálogo
  // ("exibir" diz o que aparece, configurado no painel); o preço é uma barra até o valor escolhido (no máximo = sem filtro, max null);
  // as cores são bolinhas (nome no title), com as primeiras LIMITE_CORES à vista e "+N" para abrir o resto.
  angular
    .module('luci.filtros', [])
    .component('appFiltros', {
      templateUrl: '/public/components/filtros/filtros.html',
      bindings: {
        exibir: '<',
        cores: '<',
        tamanhos: '<',
        modelagens: '<',
        categorias: '<',
        filtros: '<',
        ordens: '<',
        faixaPreco: '<',
        ativos: '<',
        onOrdem: '&',
        onPreco: '&',
        onCor: '&',
        onTamanho: '&',
        onModelagem: '&',
        onCategoria: '&',
        onLimpar: '&'
      },
      controller: 'FiltrosController'
    });

  const LIMITE_CORES = 12;

  class FiltrosController {

    // Dependências injetadas pelo Angular.
    static get $inject() {
      return ['$timeout'];
    }

    // Inicia as opções de filtro, a barra de preço e as cores visíveis.
    constructor($timeout) {
      this.$timeout = $timeout;
      this.esperaPreco = null;
      // '' = todos (um nome vazio nunca colide com um tamanho, modelagem ou categoria cadastrados).
      this.opcoesTamanho = [''];
      this.opcoesModelagem = [''];
      this.opcoesCategoria = [''];
      this.valorPreco = null;
      this.ordem = '';
      this.todasCores = false;
      this.coresVisiveis = [];
      this.coresOcultas = 0;
    }

    // Refaz opções, preço e cores quando os filtros ou as listas mudam.
    $onChanges(mudancas) {
      if (mudancas.filtros && this.filtros) {
        this.ordem = this.filtros.ordem;
      }
      if ((mudancas.filtros || mudancas.faixaPreco) && this.filtros && this.faixaPreco) {
        this.valorPreco = this.limitarPreco(this.filtros.precoMax);
      }
      if (mudancas.tamanhos) {
        this.opcoesTamanho = ['', ...(this.tamanhos || [])];
      }
      if (mudancas.modelagens) {
        this.opcoesModelagem = ['', ...(this.modelagens || [])];
      }
      if (mudancas.categorias) {
        this.opcoesCategoria = ['', ...(this.categorias || [])];
      }
      if (mudancas.cores || mudancas.filtros) {
        this.montarCores();
      }
    }

    // Fechado: as primeiras cores e, além delas, as já escolhidas (a seleção nunca fica escondida).
    montarCores() {
      const cores = this.cores || [];
      if (this.todasCores || cores.length <= LIMITE_CORES) {
        this.coresVisiveis = cores;
      } else {
        this.coresVisiveis = cores.filter((cor, indice) => indice < LIMITE_CORES || this.corAtiva(cor.nome));
      }
      this.coresOcultas = cores.length - this.coresVisiveis.length;
    }

    // Mostra todas as cores ou volta ao resumo.
    alternarCores() {
      this.todasCores = !this.todasCores;
      this.montarCores();
    }

    // Cancela a espera do preço ao sair da tela.
    $onDestroy() {
      this.$timeout.cancel(this.esperaPreco);
    }

    // Sem filtro (null) a barra fica no máximo; valor fora da faixa (link antigo) vai para a ponta.
    limitarPreco(valor) {
      if (typeof valor !== 'number') {
        return this.faixaPreco.max;
      }
      return Math.min(this.faixaPreco.max, Math.max(this.faixaPreco.min, valor));
    }

    // Posição da barra de preço em porcentagem, para pintar o trecho preenchido.
    percentualPreco() {
      const faixa = this.faixaPreco;
      if (!faixa || faixa.max <= faixa.min) {
        return 100;
      }
      return ((this.limitarPreco(this.valorPreco) - faixa.min) / (faixa.max - faixa.min)) * 100;
    }

    // O valor aparece na hora; a lista só é filtrada quando a barra para de mexer.
    mudouPreco() {
      this.$timeout.cancel(this.esperaPreco);
      this.esperaPreco = this.$timeout(() => {
        const valor = this.limitarPreco(this.valorPreco);
        if (valor >= this.faixaPreco.max) {
          this.onPreco({ max: null });
        } else {
          this.onPreco({ max: valor });
        }
      }, 250);
    }

    // Diz se a cor está entre as filtradas.
    corAtiva(nome) {
      return !!this.filtros && (this.filtros.cores || []).indexOf(nome) > -1;
    }

    // Diz se o tamanho é o filtro atual.
    tamanhoAtivo(tamanho) {
      return !!this.filtros && (this.filtros.tamanho || '') === tamanho;
    }

    // Diz se a modelagem é o filtro atual.
    modelagemAtiva(modelagem) {
      return !!this.filtros && (this.filtros.modelagem || '') === modelagem;
    }

    // Diz se a categoria é o filtro atual.
    categoriaAtiva(categoria) {
      return !!this.filtros && (this.filtros.categoria || '') === categoria;
    }

  }

  angular
    .module('luci.filtros')
    .controller('FiltrosController', FiltrosController);
})();
