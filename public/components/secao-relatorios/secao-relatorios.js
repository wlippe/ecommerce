(() => {
  'use strict';

  // <app-secao-relatorios ativa="secao === 'relatorios'" on-aviso="fn(texto, tipo)">: seção com estado e carga próprios (só o Dono).
  // Período com atalhos (hoje, 7 dias, 30 dias, este mês, mês passado) e os blocos vendas (com <app-grafico>), mais vendidos, estoque
  // e financeiro, lidos do servidor ao abrir e a cada mudança de período (resposta antiga é descartada). "Exportar CSV" baixa o bloco
  // com o mesmo período e "Imprimir" imprime só a seção (CSS de impressão). E49: comparativo com o período anterior, clientes,
  // devoluções e categoria/cor/tamanho, cada um em seu card (tabelas, sem gráfico).
  const ATALHOS = [
    { id: 'hoje', rotulo: 'Hoje' },
    { id: '7dias', rotulo: '7 dias' },
    { id: '30dias', rotulo: '30 dias' },
    { id: 'mes', rotulo: 'Este mês' },
    { id: 'mespassado', rotulo: 'Mês passado' }
  ];

  const RESUMO_INDICADORES = {
    pedidos: 'Pedidos pagos',
    faturamento: 'Faturamento',
    ticketMedio: 'Ticket médio',
    pecas: 'Peças vendidas',
    novos: 'Clientes novos'
  };

  angular
    .module('luci.secao-relatorios', ['luci.core', 'luci.grafico'])
    .component('appSecaoRelatorios', {
      templateUrl: '/public/components/secao-relatorios/secao-relatorios.html',
      bindings: {
        ativa: '<',
        onAviso: '&'
      },
      controller: 'SecaoRelatoriosController'
    });

  class SecaoRelatoriosController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$q', '$window', '$filter', 'ApiService', 'RelatorioService'];
    }

    // Guarda os serviços e inicia o período (últimos 30 dias) e os dados dos blocos.
    constructor($q, $window, $filter, ApiService, RelatorioService) {
      this.$q = $q;
      this.$window = $window;
      this.brl = $filter('brl');
      this.api = ApiService;
      this.relatorioService = RelatorioService;
      this.atalhos = ATALHOS;
      this.atalho = '30dias';
      const periodo = RelatorioService.periodo(this.atalho);
      this.de = periodo.de;
      this.ate = periodo.ate;
      this.vendas = {};
      this.pontosVendas = [];
      this.ranking = [];
      this.estoque = {};
      this.financeiro = {};
      this.comparativo = {};
      this.publico = {};
      this.retorno = {};
      this.segmentos = {};
      this.gruposSegmentos = [];
      this.diasInativos = 90;
      this.opcoesDias = [30, 60, 90, 180, 365];
      this.carregando = false;
      this.requisicao = 0;
    }

    // Carrega os relatórios quando a seção passa a ficar ativa.
    $onChanges(mudancas) {
      if (mudancas.ativa && this.ativa) {
        this.carregar();
      }
    }

    // Aplica o período do atalho escolhido (Hoje, 7 dias...) e recarrega os blocos.
    escolherAtalho(id) {
      const periodo = this.relatorioService.periodo(id);
      this.atalho = id;
      this.de = periodo.de;
      this.ate = periodo.ate;
      this.carregar();
    }

    // Datas digitadas à mão desmarcam o atalho; só consulta com as duas datas completas.
    mudarPeriodo() {
      this.atalho = null;
      this.carregar();
    }

    // Período dos campos de data no formato AAAA-MM-DD.
    periodo() {
      return { de: this.relatorioService.formatarDia(this.de), ate: this.relatorioService.formatarDia(this.ate) };
    }

    // Só a última consulta vale: a resposta de uma consulta antiga que chega depois é descartada.
    carregar() {
      const periodo = this.periodo();
      if (!periodo.de || !periodo.ate) {
        return this.$q.when();
      }
      if (!this.diasValidos()) {
        this.onAviso({ texto: 'Informe de 30 a 365 dias para os inativos.', tipo: 'erro' });
        return this.$q.when();
      }
      const numero = ++this.requisicao;
      this.carregando = true;
      return this.$q.all([
        this.relatorioService.vendas(periodo),
        this.relatorioService.maisVendidos(periodo),
        this.relatorioService.estoque(),
        this.relatorioService.financeiro(periodo),
        this.relatorioService.comparativo(periodo),
        this.relatorioService.clientes(periodo, this.diasInativos),
        this.relatorioService.devolucoes(periodo),
        this.relatorioService.segmentos(periodo)
      ]).then((respostas) => {
        if (numero !== this.requisicao) {
          return;
        }
        this.vendas = respostas[0];
        this.pontosVendas = (respostas[0].dias || []).map((d) => ({
          rotulo: this.relatorioService.diaCurto(d.data),
          valor: d.faturamento
        }));
        this.ranking = respostas[1];
        this.estoque = respostas[2];
        this.financeiro = respostas[3];
        this.comparativo = respostas[4];
        this.publico = respostas[5];
        this.retorno = respostas[6];
        this.segmentos = respostas[7];
        this.gruposSegmentos = [
          { titulo: 'Cor', lista: respostas[7].cores },
          { titulo: 'Tamanho', lista: respostas[7].tamanhos }
        ];
        // F03: sem a funcionalidade "categorias" o servidor não manda a quebra por categoria.
        if (respostas[7].categorias) {
          this.gruposSegmentos.unshift({ titulo: 'Categoria', lista: respostas[7].categorias });
        }
        this.carregando = false;
      }).catch((resposta) => {
        if (numero !== this.requisicao) {
          return;
        }
        this.carregando = false;
        if (!resposta || resposta.status !== 401) {
          this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
        }
      });
    }

    // O navegador abre o endereço e o servidor responde com o arquivo (a sessão vai pelo cookie); o estoque não usa o período.
    exportar(bloco) {
      const periodo = this.periodo();
      if (bloco !== 'estoque' && (!periodo.de || !periodo.ate)) {
        this.onAviso({ texto: 'Informe o período para exportar.', tipo: 'erro' });
        return;
      }
      if (bloco === 'clientes' && !this.diasValidos()) {
        this.onAviso({ texto: 'Informe de 30 a 365 dias para os inativos.', tipo: 'erro' });
        return;
      }
      this.$window.location.assign(this.relatorioService.urlCsv(bloco, periodo, this.diasInativos));
    }

    // Indica se os dias de inativos estão entre 30 e 365.
    diasValidos() {
      return Number.isInteger(this.diasInativos) && this.diasInativos >= 30 && this.diasInativos <= 365;
    }

    // Valor de um indicador do comparativo: dinheiro em reais, o resto inteiro.
    valorIndicador(indicador, valor) {
      if (indicador.id === 'faturamento' || indicador.id === 'ticketMedio') {
        return this.brl(valor);
      }
      return valor;
    }

    // Nome do indicador do comparativo.
    rotuloIndicador(id) {
      return RESUMO_INDICADORES[id];
    }

    // Texto da variação do indicador contra o período anterior.
    variacao(indicador) {
      return this.relatorioService.textoVariacao(indicador.variacao);
    }

    // Taxa de devolução: sem pedidos pagos no período não há taxa (null).
    textoTaxa() {
      if (this.retorno.taxa === null || this.retorno.taxa === undefined) {
        return '—';
      }
      return this.percentual(this.retorno.taxa);
    }

    // "2026-11-29 05:16:52" -> "29/11/2026".
    dataMotivo(data) {
      return this.relatorioService.diaCompleto(data);
    }

    // Período anterior do comparativo por extenso (vazio sem comparativo).
    textoPeriodoAnterior() {
      if (!this.comparativo.deAnterior) {
        return '';
      }
      return this.relatorioService.diaCompleto(this.comparativo.deAnterior) + ' a ' + this.relatorioService.diaCompleto(this.comparativo.ateAnterior);
    }

    // Marca o body para o CSS de impressão esconder o painel e deixar só os relatórios.
    imprimir() {
      const corpo = this.$window.document.body;
      corpo.classList.add('imprimindo-relatorio');
      this.$window.addEventListener('afterprint', () => corpo.classList.remove('imprimindo-relatorio'), { once: true });
      this.$window.print();
    }

    // Período escolhido por extenso, para o título e a impressão.
    textoPeriodo() {
      const periodo = this.periodo();
      if (!periodo.de || !periodo.ate) {
        return '';
      }
      return this.relatorioService.diaCompleto(periodo.de) + ' a ' + this.relatorioService.diaCompleto(periodo.ate);
    }

    // Valor em reais formatado (filtro brl).
    moeda(valor) {
      return this.brl(valor);
    }

    // Percentual com uma casa decimal em pt-BR.
    percentual(valor) {
      return Number(valor || 0).toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + '%';
    }

    // Nota do card de estoque sobre os produtos sem custo.
    notaCustoEstoque() {
      const sem = this.estoque.produtosSemCusto || 0;
      if (!sem) {
        return 'Todos os produtos com estoque têm custo';
      }
      return 'Só de quem tem custo: ' + sem + ' de ' + this.estoque.produtos + ' produtos estão sem custo';
    }

    // Sem nenhuma peça com custo no período a margem não existe (null): mostra traço em vez de zero.
    textoMargem() {
      if (this.financeiro.margem === null || this.financeiro.margem === undefined) {
        return '—';
      }
      return this.brl(this.financeiro.margem);
    }

    // Nota da margem bruta: sobre qual receita ela foi calculada.
    notaMargem() {
      if (this.financeiro.margemPercentual === null || this.financeiro.margemPercentual === undefined) {
        return 'Nenhuma peça vendida tinha custo';
      }
      return this.percentual(this.financeiro.margemPercentual) + ' da receita dos itens com custo';
    }

  }

  angular
    .module('luci.secao-relatorios')
    .controller('SecaoRelatoriosController', SecaoRelatoriosController);
})();
