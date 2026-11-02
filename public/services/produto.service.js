(() => {
  'use strict';

  // Produtos do painel: listagem com situação do estoque, cadastro (com imagens) e alteração.
  class ProdutoService {

    static get $inject() {
      return ['ApiService', 'EstoqueService'];
    }

    constructor(ApiService, EstoqueService) {
      this.api = ApiService;
      this.estoqueService = EstoqueService;
    }

    listar() {
      return this.api.get('/api/produtos').then((lista) => this.estoqueService.comSituacao(lista || [], 'estoqueTotal'));
    }

    cadastrar(produto) {
      const formulario = new FormData();
      this.anexar(formulario, 'nome', produto.nome);
      this.anexar(formulario, 'sku', produto.sku);
      this.anexar(formulario, 'modelo', produto.modelo);
      this.anexar(formulario, 'preco', produto.preco);
      this.anexar(formulario, 'preco_promocional', produto.precoPromocional);
      this.anexar(formulario, 'status', produto.status);
      this.anexar(formulario, 'descricao', produto.descricao);

      (produto.imagens || []).forEach((arquivo) => formulario.append('imagens[]', arquivo));
      return this.api.postArquivos('/api/produtos/cadastrar', formulario);
    }

    // Só os dados básicos: imagens e variações não mudam por aqui. Todos os campos vão, pois o servidor regrava a linha inteira.
    alterar(produto) {
      return this.api.post('/api/produtos/alterar', {
        id: produto.id,
        nome: produto.nome,
        sku: produto.sku,
        modelo: produto.modelo,
        preco: produto.preco,
        preco_promocional: produto.precoPromocional,
        status: produto.status,
        descricao: produto.descricao
      });
    }

    anexar(formulario, campo, valor) {
      if (valor !== null && valor !== undefined && valor !== '') {
        formulario.append(campo, String(valor));
      }
    }

  }

  angular
    .module('luci.core')
    .service('ProdutoService', ProdutoService);
})();
