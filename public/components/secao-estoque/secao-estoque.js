(() => {
  'use strict';

  // <app-secao-estoque variacoes="..." tamanhos="..." on-movimentar="fn(variacao)" on-excluir="fn(variacao)">: tabela de variações
  // com busca, colunas ordenáveis e paginação. O tamanho ordena pela ordem cadastrada (lista de tamanhos), não pelo nome.
  // Excluir só avisa o container, que pede a confirmação.
  angular
    .module('luci.secao-estoque', ['luci.core'])
    .component('appSecaoEstoque', {
      templateUrl: '/public/components/secao-estoque/secao-estoque.html',
      bindings: {
        variacoes: '<',
        tamanhos: '<',
        onMovimentar: '&',
        onExcluir: '&'
      },
      controller: 'SecaoEstoqueController'
    });

  class SecaoEstoqueController {

    static get $inject() {
      return ['EstoqueService', 'PAINEL_CONFIG'];
    }

    constructor(EstoqueService, PAINEL_CONFIG) {
      this.estoqueService = EstoqueService;
      this.porPagina = PAINEL_CONFIG.porPagina;
      this.colunas = [
        { campo: 'produto', rotulo: 'Produto', valor: (v) => v.nomeProduto },
        { campo: 'cor', rotulo: 'Cor', valor: (v) => v.cor },
        { campo: 'tamanho', rotulo: 'Tamanho', valor: (v) => this.posicaoTamanho(v.tamanho) },
        { campo: 'quantidade', rotulo: 'Quantidade', valor: (v) => v.quantidade },
        { campo: 'situacao', rotulo: 'Situação', valor: (v) => v.quantidade }
      ];
      this.filtro = { termo: '' };
      this.ordem = null;
      this.pagina = 1;
      this.totalPaginas = 1;
      this.linhas = [];
    }

    $onChanges(mudancas) {
      if (mudancas.variacoes || mudancas.tamanhos) {
        this.aplicar();
      }
    }

    // Tamanho fora da lista vai para o fim.
    posicaoTamanho(nome) {
      const posicao = (this.tamanhos || []).findIndex((t) => t.nome === nome);
      return posicao === -1 ? null : posicao;
    }

    filtrar(filtro) {
      this.filtro = filtro;
      this.pagina = 1;
      this.aplicar();
    }

    ordenarPor(campo) {
      this.ordem = this.estoqueService.alternarOrdem(this.ordem, campo);
      this.pagina = 1;
      this.aplicar();
    }

    irParaPagina(pagina) {
      this.pagina = pagina;
      this.aplicar();
    }

    iconeOrdem(campo) {
      return this.estoqueService.iconeOrdem(this.ordem, campo);
    }

    ariaOrdem(campo) {
      return this.estoqueService.ariaOrdem(this.ordem, campo);
    }

    aplicar() {
      let lista = this.estoqueService.filtrar(this.variacoes || [], this.filtro, 'nomeProduto');
      if (this.ordem) {
        const coluna = this.colunas.find((c) => c.campo === this.ordem.campo);
        lista = this.estoqueService.ordenar(lista, coluna.valor, this.ordem.crescente);
      }
      const resultado = this.estoqueService.paginar(lista, this.pagina, this.porPagina);
      this.linhas = resultado.itens;
      this.pagina = resultado.pagina;
      this.totalPaginas = resultado.totalPaginas;
    }

  }

  angular
    .module('luci.secao-estoque')
    .controller('SecaoEstoqueController', SecaoEstoqueController);
})();
