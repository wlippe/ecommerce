(() => {
  'use strict';

  const LIMITE_ESTOQUE_BAIXO = 5;
  const ALERTAS_EXIBIDOS = 3;
  const MENSAGEM_ERRO = 'Não foi possível concluir a operação. Tente novamente.';

  class AdminService {

    static get $inject() {
      return ['$http', '$q', '$window'];
    }

    constructor($http, $q, $window) {
      this.$http = $http;
      this.$q = $q;
      this.$window = $window;
    }

    // Respostas da API vêm como {data}; o token CSRF é anexado pelo CsrfInterceptor.
    get(url) {
      return this.responder(this.$http.get(url));
    }

    post(url, dados) {
      return this.responder(this.$http.post(url, dados));
    }

    // FormData vai como está: o navegador monta o multipart com o boundary.
    postArquivos(url, formulario) {
      return this.responder(this.$http.post(url, formulario, {
        headers: { 'Content-Type': undefined },
        transformRequest: angular.identity
      }));
    }

    responder(requisicao) {
      return requisicao
        .then((resposta) => resposta.data && resposta.data.data)
        .catch((resposta) => this.tratarFalha(resposta));
    }

    // Sessão expirada (401) volta para o login.
    tratarFalha(resposta) {
      if (resposta && resposta.status === 401) {
        this.$window.location.href = '/admin/login';
      }
      return this.$q.reject(resposta);
    }

    // Mensagem amigável a partir do erro da API: primeiro erro de campo, senão a mensagem geral.
    mensagemErro(resposta) {
      const erro = resposta && resposta.data && resposta.data.error;
      if (!erro) {
        return MENSAGEM_ERRO;
      }
      const detalhes = erro.details ? Object.keys(erro.details).map((campo) => erro.details[campo]) : [];
      return detalhes[0] || erro.message || MENSAGEM_ERRO;
    }

    usuarioAtual() {
      return this.get('/api/usuarios/atual');
    }

    sair() {
      return this.post('/admin/sair', {});
    }

    produtos() {
      return this.get('/api/produtos').then((lista) => this.comSituacao(lista || [], 'estoqueTotal'));
    }

    recentes() {
      return this.get('/api/painel/recentes').then((lista) => this.comSituacao(lista || [], 'estoqueTotal'));
    }

    variacoes() {
      return this.get('/api/estoque').then((lista) => this.comSituacao(lista || [], 'quantidade'));
    }

    resumo() {
      return this.get('/api/painel/resumo');
    }

    alertas() {
      return this.get('/api/painel/alertas').then((lista) => {
        lista = lista || [];
        return {
          total: lista.length,
          itens: lista.slice(0, ALERTAS_EXIBIDOS).map((variacao) => ({
            tipo: variacao.quantidade <= 0 ? 'danger' : 'warn',
            nome: variacao.nomeProduto,
            detalhe: [variacao.sku, variacao.cor, variacao.tamanho].filter((parte) => parte).join(' · '),
            quantidade: variacao.quantidade
          }))
        };
      });
    }

    // tipo: 'tamanhos', 'cores' ou 'modelos' (mesmo nome da rota).
    opcoes(tipo) {
      return this.get('/api/' + tipo).then((lista) => lista || []);
    }

    salvarOpcao(tipo, item) {
      const dados = { nome: item.nome };
      if (item.id) {
        dados.id = item.id;
      }
      if (item.hex) {
        dados.hex = item.hex;
      }
      return this.post('/api/' + tipo + '/salvar', dados);
    }

    removerOpcao(tipo, item) {
      return this.post('/api/' + tipo + '/remover', { id: item.id });
    }

    cadastrarProduto(produto) {
      const formulario = new FormData();
      this.anexar(formulario, 'nome', produto.nome);
      this.anexar(formulario, 'sku', produto.sku);
      this.anexar(formulario, 'modelo', produto.modelo);
      this.anexar(formulario, 'preco', produto.preco);
      this.anexar(formulario, 'preco_promocional', produto.precoPromocional);
      this.anexar(formulario, 'status', produto.status);
      this.anexar(formulario, 'descricao', produto.descricao);

      const variacoes = produto.variacoes || {};
      (variacoes.cores || []).forEach((cor) => {
        (variacoes.tamanhos || []).forEach((tamanho) => {
          const quantidade = (variacoes.estoque || {})[cor + '|' + tamanho];
          formulario.append('estoque[' + cor + '][' + tamanho + ']', String(quantidade || 0));
        });
      });

      (produto.imagens || []).forEach((arquivo) => formulario.append('imagens[]', arquivo));
      return this.postArquivos('/api/produtos/cadastrar', formulario);
    }

    // Só os dados básicos: imagens e variações não mudam por aqui. Todos os campos vão, pois o servidor regrava a linha inteira.
    alterarProduto(produto) {
      return this.post('/api/produtos/alterar', {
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

    movimentarEstoque(movimentacao) {
      return this.post('/api/estoque/movimentar', {
        id_produto: movimentacao.produto,
        cor: movimentacao.cor,
        tamanho: movimentacao.tamanho,
        tipo: movimentacao.tipo,
        quantidade: movimentacao.quantidade,
        referencia: movimentacao.referencia,
        observacoes: movimentacao.observacoes
      });
    }

    iniciais(nome) {
      const partes = String(nome || '').trim().split(/\s+/).filter((parte) => parte);
      if (!partes.length) {
        return 'AD';
      }
      const ultima = partes.length > 1 ? partes[partes.length - 1][0] : '';
      return (partes[0][0] + ultima).toUpperCase();
    }

    situacao(quantidade) {
      if (quantidade <= 0) {
        return { tipo: 'out', texto: 'Sem estoque' };
      }
      if (quantidade <= LIMITE_ESTOQUE_BAIXO) {
        return { tipo: 'low', texto: 'Estoque baixo' };
      }
      return { tipo: 'ok', texto: 'Disponível' };
    }

    comSituacao(lista, campo) {
      return lista.map((item) => Object.assign({}, item, { situacao: this.situacao(item[campo]) }));
    }

    normalizar(texto) {
      return String(texto).toLocaleLowerCase('pt-BR');
    }

    // campoNome: 'nome' nos produtos, 'nomeProduto' nas variações.
    filtrar(lista, filtro, campoNome = 'nome') {
      const termo = this.normalizar(((filtro && filtro.termo) || '').trim());
      const situacao = (filtro && filtro.situacao) || '';
      return lista.filter((item) => {
        return (!termo || this.normalizar(item[campoNome]).includes(termo)) &&
          (!situacao || item.situacao.texto === situacao);
      });
    }

    opcoesSituacaoProdutos() {
      return this.opcoesSituacao('Todos', ['Disponíveis', 'Estoque baixo', 'Sem estoque']);
    }

    opcoesSituacaoEstoque() {
      return this.opcoesSituacao('Todas as situações', ['Disponível', 'Estoque baixo', 'Sem estoque']);
    }

    opcoesSituacao(rotuloTodos, rotulos) {
      return [
        { valor: '', rotulo: rotuloTodos },
        { valor: 'Disponível', rotulo: rotulos[0] },
        { valor: 'Estoque baixo', rotulo: rotulos[1] },
        { valor: 'Sem estoque', rotulo: rotulos[2] }
      ];
    }

  }

  angular
    .module('luci.core')
    .service('AdminService', AdminService);
})();
