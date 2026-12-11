(() => {
  'use strict';

  // Relatórios do painel (E48 e E49, só o Dono): vendas, mais vendidos, estoque, financeiro, clientes, devoluções, categoria/cor/tamanho e
  // comparativo, com o período em AAAA-MM-DD.
  // Pedido pago = pagamento aprovado e situação pago, revisão ou concluído, pela data do pagamento. O CSV é baixado pelo navegador.
  class RelatorioService {

    // Dependências injetadas pelo AngularJS.
    static get $inject() {
      return ['ApiService'];
    }

    // Guarda o ApiService.
    constructor(ApiService) {
      this.api = ApiService;
    }

    // Faturamento, pedidos e ticket médio do período, com o total por dia.
    vendas(periodo) {
      return this.api.get('/api/relatorios/vendas' + this.query(periodo));
    }

    // Ranking dos produtos mais vendidos do período.
    maisVendidos(periodo) {
      return this.api.get('/api/relatorios/mais-vendidos' + this.query(periodo));
    }

    // Inventário do estoque (não depende do período).
    estoque() {
      return this.api.get('/api/relatorios/estoque');
    }

    // Recebido, descontos, frete, estornos e margem do período.
    financeiro(periodo) {
      return this.api.get('/api/relatorios/financeiro' + this.query(periodo));
    }

    // E49: clientes (dias = janela dos inativos, 30 a 365), devoluções, categoria/cor/tamanho e comparativo com o período anterior.
    clientes(periodo, dias) {
      return this.api.get('/api/relatorios/clientes' + this.query(Object.assign({ dias: dias }, periodo)));
    }

    // Devoluções do período, taxa e motivos.
    devolucoes(periodo) {
      return this.api.get('/api/relatorios/devolucoes' + this.query(periodo));
    }

    // Peças e receita por categoria, cor e tamanho.
    segmentos(periodo) {
      return this.api.get('/api/relatorios/segmentos' + this.query(periodo));
    }

    // Período contra o anterior de mesmo tamanho.
    comparativo(periodo) {
      return this.api.get('/api/relatorios/comparativo' + this.query(periodo));
    }

    // Endereço do CSV de um bloco ('vendas', 'mais-vendidos', 'estoque', 'financeiro', 'clientes', 'devolucoes', 'segmentos' ou
    // 'comparativo'), com o mesmo período da tela (e os dias dos inativos, nos clientes).
    urlCsv(bloco, periodo, dias) {
      const extras = { bloco: bloco };
      if (bloco === 'clientes') {
        extras.dias = dias;
      }
      return '/api/relatorios/csv' + this.query(Object.assign(extras, periodo));
    }

    // Variação em % do comparativo: sem anterior (null) mostra traço; senão com sinal e uma casa.
    textoVariacao(variacao) {
      if (variacao === null || variacao === undefined) {
        return '—';
      }
      const texto = Math.abs(variacao).toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
      if (variacao > 0) {
        return '+' + texto + '%';
      }
      if (variacao < 0) {
        return '−' + texto + '%';
      }
      return texto + '%';
    }

    // Monta a query string (de, ate e extras), ignorando parâmetros vazios.
    query(params) {
      const partes = Object.keys(params || {})
        .filter((chave) => params[chave] !== null && params[chave] !== undefined && params[chave] !== '')
        .map((chave) => encodeURIComponent(chave) + '=' + encodeURIComponent(params[chave]));
      return partes.length ? '?' + partes.join('&') : '';
    }

    // Date local -> AAAA-MM-DD; Date vazio ou inválido vira null.
    formatarDia(data) {
      if (!(data instanceof Date) || isNaN(data.getTime())) {
        return null;
      }
      const mes = String(data.getMonth() + 1).padStart(2, '0');
      const dia = String(data.getDate()).padStart(2, '0');
      return data.getFullYear() + '-' + mes + '-' + dia;
    }

    // Atalhos do período: cada um devolve {de, ate} em Date (hoje, 7 dias e 30 dias contam o dia de hoje).
    periodo(atalho, hoje) {
      const base = hoje || new Date();
      const fim = new Date(base.getFullYear(), base.getMonth(), base.getDate());
      const ano = fim.getFullYear();
      const mes = fim.getMonth();
      if (atalho === 'hoje') {
        return { de: fim, ate: fim };
      }
      if (atalho === '7dias') {
        return { de: new Date(ano, mes, fim.getDate() - 6), ate: fim };
      }
      if (atalho === '30dias') {
        return { de: new Date(ano, mes, fim.getDate() - 29), ate: fim };
      }
      if (atalho === 'mes') {
        return { de: new Date(ano, mes, 1), ate: fim };
      }
      return { de: new Date(ano, mes - 1, 1), ate: new Date(ano, mes, 0) };
    }

    // "2026-11-05" -> "05/11".
    diaCurto(data) {
      return String(data).substring(8, 10) + '/' + String(data).substring(5, 7);
    }

    // "2026-11-05" -> "05/11/2026".
    diaCompleto(data) {
      return this.diaCurto(data) + '/' + String(data).substring(0, 4);
    }

  }

  angular
    .module('luci.core')
    .service('RelatorioService', RelatorioService);
})();
