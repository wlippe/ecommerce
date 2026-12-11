(() => {
  'use strict';

  // Produtos do painel: listagem com situação do estoque, cadastro e alteração (com a galeria de imagens; a primeira é a capa).
  class ProdutoService {

    // Dependências injetadas pelo AngularJS.
    static get $inject() {
      return ['ApiService', 'EstoqueService'];
    }

    // Guarda o ApiService e o EstoqueService.
    constructor(ApiService, EstoqueService) {
      this.api = ApiService;
      this.estoqueService = EstoqueService;
    }

    // Produtos do painel, com a situação do estoque.
    listar() {
      return this.api.get('/api/produtos').then((lista) => this.estoqueService.comSituacao(lista || [], 'estoqueTotal'));
    }

    // Cadastra o produto (multipart: dados, tamanhos e imagens).
    cadastrar(produto) {
      const formulario = this.montarFormulario(produto);
      (produto.imagens || []).forEach((imagem) => formulario.append('imagens[]', imagem.file));
      return this.api.postArquivos('/api/produtos/cadastrar', formulario);
    }

    // Todos os campos vão, pois o servidor regrava a linha inteira. ordem_imagens[] é a galeria final: o nome do arquivo
    // de cada imagem já salva ou "nova" para cada arquivo enviado em imagens[], na mesma ordem.
    alterar(produto) {
      const formulario = this.montarFormulario(produto);
      formulario.append('id', String(produto.id));
      formulario.append('imagens_editadas', '1');
      (produto.imagens || []).forEach((imagem) => {
        if (imagem.file) {
          formulario.append('ordem_imagens[]', 'nova');
          formulario.append('imagens[]', imagem.file);
        } else {
          formulario.append('ordem_imagens[]', imagem.arquivo);
        }
      });
      return this.api.postArquivos('/api/produtos/alterar', formulario);
    }

    // Exclui o produto (409 se já foi vendido: arquive).
    remover(produto) {
      return this.api.post('/api/produtos/remover', { id: produto.id });
    }

    // Monta o FormData do produto com os campos e as imagens.
    montarFormulario(produto) {
      const formulario = new FormData();
      this.anexar(formulario, 'nome', produto.nome);
      this.anexar(formulario, 'sku', produto.sku);
      this.anexar(formulario, 'modelagem', produto.modelagem);
      this.anexar(formulario, 'categoria', produto.categoria);
      this.anexar(formulario, 'preco', produto.preco);
      this.anexar(formulario, 'preco_promocional', produto.precoPromocional);
      this.anexar(formulario, 'custo', produto.custo);
      this.anexar(formulario, 'status', produto.status);
      this.anexar(formulario, 'descricao', produto.descricao);
      // Peso digitado em gramas, enviado em kg com 3 casas ("0.300").
      if (Number.isInteger(produto.pesoGramas)) {
        this.anexar(formulario, 'peso', (produto.pesoGramas / 1000).toFixed(3));
      }
      this.anexar(formulario, 'altura', produto.altura);
      this.anexar(formulario, 'largura', produto.largura);
      this.anexar(formulario, 'comprimento', produto.comprimento);
      (produto.tamanhos || []).forEach((tamanho) => formulario.append('tamanhos[]', tamanho));
      return formulario;
    }

    // Acrescenta o campo ao formulário só se tiver valor.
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
