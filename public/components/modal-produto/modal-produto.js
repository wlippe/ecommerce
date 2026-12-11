(() => {
  'use strict';

  // <app-modal-produto aberto="..." produto="..." modelagens="..." categorias="..." tamanhos="..." on-fechar on-salvar="fn(produto)" on-aviso="fn(tipo, texto)">:
  // cadastro e edição do produto, com peso e medidas para o frete, a grade de tamanhos (quais o produto tem) e a galeria de
  // imagens (a primeira é a capa). O peso é digitado em gramas; o ProdutoService envia em kg.
  const MEDIDAS_PADRAO = { pesoGramas: 300, altura: 2, largura: 20, comprimento: 30 };
  const PESO_MAXIMO_GRAMAS = 30000;
  const MEDIDA_MAXIMA = 100;
  angular
    .module('luci.modal-produto', ['luci.modal', 'luci.status', 'luci.galeria-upload'])
    .component('appModalProduto', {
      templateUrl: '/public/components/modal-produto/modal-produto.html',
      bindings: {
        aberto: '<',
        produto: '<',
        modelagens: '<',
        categorias: '<',
        comCategorias: '<',
        tamanhos: '<',
        onFechar: '&',
        onSalvar: '&',
        onAviso: '&'
      },
      controller: 'ModalProdutoController'
    });

  class ModalProdutoController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$q'];
    }

    // Começa com o formulário de cadastro em branco.
    constructor($q) {
      this.$q = $q;
      this.imagens = [];
      this.salvando = false;
      this.opcoesCategoria = [];
      this.reiniciar();
    }

    // Preenche o formulário na edição e atualiza categorias e grade quando as listas mudam.
    $onChanges(mudancas) {
      if (mudancas.produto && this.produto) {
        this.preencher(this.produto);
      }
      if (mudancas.categorias || mudancas.produto) {
        this.montarCategorias();
      }
      // Cadastro novo começa com todos os tamanhos marcados.
      if (mudancas.tamanhos && !this.form.id && !this.gradeAlterada) {
        this.form = Object.assign({}, this.form, { tamanhos: this.todosTamanhos() });
      }
    }

    // Descarta as prévias de imagem e volta o formulário ao cadastro em branco.
    reiniciar() {
      this.imagens.filter((imagem) => imagem.file).forEach((imagem) => URL.revokeObjectURL(imagem.url));
      this.form = {
        id: null,
        nome: '',
        sku: '',
        modelagem: null,
        categoria: null,
        preco: null,
        precoPromocional: null,
        custo: null,
        status: 'ativo',
        descricao: '',
        pesoGramas: MEDIDAS_PADRAO.pesoGramas,
        altura: MEDIDAS_PADRAO.altura,
        largura: MEDIDAS_PADRAO.largura,
        comprimento: MEDIDAS_PADRAO.comprimento,
        tamanhos: this.todosTamanhos()
      };
      this.gradeAlterada = false;
      this.imagens = [];
    }

    // Categorias do select: as ativas e, na edição, a que o produto já tem mesmo inativa.
    montarCategorias() {
      const atual = this.form.categoria;
      this.opcoesCategoria = (this.categorias || []).filter((categoria) => categoria.ativo || categoria.nome === atual);
    }

    // Nomes de todos os tamanhos cadastrados, na ordem.
    todosTamanhos() {
      return (this.tamanhos || []).map((tamanho) => tamanho.nome);
    }

    // Diz se o tamanho está marcado na grade do produto.
    isNaGrade(nome) {
      return this.form.tamanhos.indexOf(nome) > -1;
    }

    // Marca ou desmarca o tamanho mantendo a ordem dos tamanhos cadastrados.
    alternarTamanho(nome) {
      const marcados = this.form.tamanhos;
      let novos = marcados.concat([nome]);
      if (marcados.indexOf(nome) > -1) {
        novos = marcados.filter((item) => item !== nome);
      }
      const ordem = this.todosTamanhos();
      novos.sort((a, b) => ordem.indexOf(a) - ordem.indexOf(b));
      this.gradeAlterada = true;
      this.form = Object.assign({}, this.form, { tamanhos: novos });
    }

    // Marca ou desmarca todos os tamanhos da grade.
    marcarTodos(marcar) {
      this.gradeAlterada = true;
      this.form = Object.assign({}, this.form, { tamanhos: marcar ? this.todosTamanhos() : [] });
    }

    // Edição: os dados no mesmo formato do cadastro e as imagens já salvas, identificadas pelo nome do arquivo.
    preencher(produto) {
      this.reiniciar();
      this.form = {
        id: produto.id,
        nome: produto.nome,
        sku: produto.sku || '',
        modelagem: produto.modelagem,
        categoria: produto.categoria,
        preco: produto.preco,
        precoPromocional: produto.precoPromocional,
        custo: produto.custo,
        status: produto.status,
        descricao: produto.descricao || '',
        pesoGramas: produto.peso ? Math.round(produto.peso * 1000) : MEDIDAS_PADRAO.pesoGramas,
        altura: produto.altura || MEDIDAS_PADRAO.altura,
        largura: produto.largura || MEDIDAS_PADRAO.largura,
        comprimento: produto.comprimento || MEDIDAS_PADRAO.comprimento,
        tamanhos: (produto.tamanhos || []).slice()
      };
      this.imagens = (produto.imagens || []).map((url, indice) => ({
        id: 'salva-' + indice,
        url: url,
        arquivo: url.split('/').pop(),
        nome: 'Imagem ' + (indice + 1)
      }));
    }

    // Peso de 1 g a 30 kg e medidas de 1 a 100 cm (o servidor confere de novo).
    validarMedidas() {
      const form = this.form;
      if (!Number.isInteger(form.pesoGramas) || form.pesoGramas < 1 || form.pesoGramas > PESO_MAXIMO_GRAMAS) {
        return 'Informe o peso de 1 a ' + PESO_MAXIMO_GRAMAS + ' g.';
      }
      const medidas = [form.altura, form.largura, form.comprimento];
      if (medidas.some((medida) => !Number.isInteger(medida) || medida < 1 || medida > MEDIDA_MAXIMA)) {
        return 'Informe altura, largura e comprimento de 1 a ' + MEDIDA_MAXIMA + ' cm.';
      }
      return null;
    }

    // Limpa o formulário e avisa o container que o modal fechou.
    aoFechar() {
      this.reiniciar();
      this.onFechar();
    }

    // Recebe a galeria editada pelo componente de imagens.
    atualizarImagens(imagens) {
      this.imagens = imagens;
    }

    // Em caso de erro o formulário continua preenchido para correção.
    enviar() {
      if (this.salvando) {
        return;
      }
      if (!this.form.tamanhos.length) {
        this.onAviso({ tipo: 'erro', texto: 'Selecione pelo menos um tamanho para o produto.' });
        return;
      }
      const erroMedidas = this.validarMedidas();
      if (erroMedidas) {
        this.onAviso({ tipo: 'erro', texto: erroMedidas });
        return;
      }
      this.salvando = true;
      const produto = Object.assign({}, this.form, { imagens: this.imagens });
      this.$q.when(this.onSalvar({ produto: produto }))
        .catch(angular.noop)
        .finally(() => {
          this.salvando = false;
        });
    }

  }

  angular
    .module('luci.modal-produto')
    .controller('ModalProdutoController', ModalProdutoController);
})();
