(() => {
  'use strict';

  // <app-grafico pontos="[{rotulo, valor}]" rotulo="texto para leitor de tela" legenda="Faturamento" formato="moeda|inteiro">: gráfico de
  // barras em SVG próprio (sem biblioteca). Eixos e rótulos são HTML em rem; cada barra tem dica com o valor (title) e uma tabela
  // alternativa para leitor de tela. O gráfico é só exibição: quem usa passa os pontos já na ordem.
  const MAXIMO_ROTULOS = 8;
  const OCUPACAO_BARRA = 0.7;

  angular
    .module('luci.grafico', ['luci.core'])
    .component('appGrafico', {
      templateUrl: '/public/components/grafico/grafico.html',
      bindings: {
        pontos: '<',
        rotulo: '@',
        legenda: '@?',
        formato: '@?'
      },
      controller: 'GraficoController'
    });

  class GraficoController {

    // Dependências injetadas pelo Angular.
    static get $inject() {
      return ['$filter'];
    }

    // Prepara o filtro de moeda e as listas do gráfico.
    constructor($filter) {
      this.brl = $filter('brl');
      this.barras = [];
      this.ticks = [];
      this.rotulosX = [];
    }

    // Remonta o gráfico quando os pontos mudam.
    $onChanges() {
      this.montar();
    }

    // Formata o valor como moeda ou número inteiro, conforme o formato do gráfico.
    formatar(valor) {
      if (this.formato === 'moeda') {
        return this.brl(valor);
      }
      return String(Math.round(valor));
    }

    // Maior valor arredondado para 1, 2, 5 ou 10 vezes uma potência de dez, para a escala ter números redondos.
    escala(maximo) {
      if (!(maximo > 0)) {
        return 1;
      }
      const potencia = Math.pow(10, Math.floor(Math.log10(maximo)));
      const fracao = maximo / potencia;
      let passo = 10;
      if (fracao <= 1) {
        passo = 1;
      } else if (fracao <= 2) {
        passo = 2;
      } else if (fracao <= 5) {
        passo = 5;
      }
      return passo * potencia;
    }

    // Calcula barras, marcas do eixo y e rótulos do eixo x (em porcentagem do desenho).
    montar() {
      const pontos = this.pontos || [];
      const total = pontos.length;
      const topo = this.escala(Math.max.apply(null, [0].concat(pontos.map((p) => Number(p.valor) || 0))));
      const fatia = total ? 100 / total : 100;
      this.barras = pontos.map((p, i) => {
        const valor = Number(p.valor) || 0;
        const largura = fatia * OCUPACAO_BARRA;
        return {
          x: i * fatia,
          largura: fatia,
          xBarra: i * fatia + (fatia - largura) / 2,
          larguraBarra: largura,
          altura: valor / topo * 100,
          titulo: p.rotulo + ': ' + this.formatar(valor)
        };
      });
      this.ticks = [0, 50, 100].map((pos) => ({ pos: pos, texto: this.formatar(topo * pos / 100) }));
      const passo = Math.max(1, Math.ceil(total / MAXIMO_ROTULOS));
      this.rotulosX = [];
      pontos.forEach((p, i) => {
        if (i % passo === 0) {
          this.rotulosX.push({ pos: (i + 0.5) * fatia, texto: p.rotulo });
        }
      });
    }

  }

  angular
    .module('luci.grafico')
    .controller('GraficoController', GraficoController);
})();
