(() => {
  'use strict';

  // <app-secao-produtos produtos="..." on-novo on-editar="fn(produto)" on-excluir="fn(produto)">: tabela de produtos com busca,
  // colunas ordenáveis e paginação. Excluir só avisa o container, que pede a confirmação.
  // A situação ordena pelo estoque total, que é de onde ela vem; produto arquivado ganha o selo "Arquivado" ao lado.
  const COLUNAS = [
    { campo: 'nome', rotulo: 'Produto', valor: (p) => p.nome },
    { campo: 'modelagem', rotulo: 'Modelagem', valor: (p) => p.modelagem },
    { campo: 'preco', rotulo: 'Preço', valor: (p) => p.preco },
    { campo: 'estoqueTotal', rotulo: 'Estoque total', valor: (p) => p.estoqueTotal },
    { campo: 'situacao', rotulo: 'Situação', valor: (p) => p.estoqueTotal }
  ];

  angular
    .module('luci.secao-produtos', ['luci.core'])
    .component('appSecaoProdutos', {
      templateUrl: '/public/components/secao-produtos/secao-produtos.html',
      bindings: {
        produtos: '<',
        onNovo: '&',
        onEditar: '&',
        onExcluir: '&'
      },
      controller: 'SecaoProdutosController'
    });

  class SecaoProdutosController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['EstoqueService', 'PAINEL_CONFIG'];
    }

    // Guarda o serviço de listas e inicia busca, ordem e paginação da tabela.
    constructor(EstoqueService, PAINEL_CONFIG) {
      this.estoqueService = EstoqueService;
      this.porPagina = PAINEL_CONFIG.porPagina;
      this.colunas = COLUNAS;
      this.filtro = { termo: '' };
      this.ordem = null;
      this.pagina = 1;
      this.totalPaginas = 1;
      this.linhas = [];
    }

    // Reaplica busca, ordem e página quando a lista de produtos muda.
    $onChanges(mudancas) {
      if (mudancas.produtos) {
        this.aplicar();
      }
    }

    // Guarda o termo da busca e volta para a primeira página.
    filtrar(filtro) {
      this.filtro = filtro;
      this.pagina = 1;
      this.aplicar();
    }

    // Alterna a ordenação pela coluna e volta para a primeira página.
    ordenarPor(campo) {
      this.ordem = this.estoqueService.alternarOrdem(this.ordem, campo);
      this.pagina = 1;
      this.aplicar();
    }

    // Vai para a página pedida.
    irParaPagina(pagina) {
      this.pagina = pagina;
      this.aplicar();
    }

    // Ícone do cabeçalho conforme o sentido da ordenação da coluna.
    iconeOrdem(campo) {
      return this.estoqueService.iconeOrdem(this.ordem, campo);
    }

    // Valor de aria-sort do cabeçalho da coluna.
    ariaOrdem(campo) {
      return this.estoqueService.ariaOrdem(this.ordem, campo);
    }

    // Filtra, ordena e pagina a lista de produtos.
    aplicar() {
      let lista = this.estoqueService.filtrar(this.produtos || [], this.filtro);
      if (this.ordem) {
        const coluna = COLUNAS.find((c) => c.campo === this.ordem.campo);
        lista = this.estoqueService.ordenar(lista, coluna.valor, this.ordem.crescente);
      }
      const resultado = this.estoqueService.paginar(lista, this.pagina, this.porPagina);
      this.linhas = resultado.itens;
      this.pagina = resultado.pagina;
      this.totalPaginas = resultado.totalPaginas;
    }

  }

  angular
    .module('luci.secao-produtos')
    .controller('SecaoProdutosController', SecaoProdutosController);
})();
