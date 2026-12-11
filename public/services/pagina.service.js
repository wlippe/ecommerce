(() => {
  'use strict';

  // Páginas institucionais (termos, privacidade, trocas, entrega e contato; os mesmos slugs de ModelPagina no servidor).
  const PAGINAS = [
    { slug: 'termos', rotulo: 'Termos de uso', caminho: '/termos' },
    { slug: 'privacidade', rotulo: 'Privacidade', caminho: '/privacidade' },
    { slug: 'trocas', rotulo: 'Trocas e devoluções', caminho: '/trocas' },
    { slug: 'entrega', rotulo: 'Entrega', caminho: '/entrega' },
    { slug: 'contato', rotulo: 'Contato', caminho: '/contato' }
  ];
  const PREFIXO_SUBTITULO = '## ';
  // Perguntas frequentes (E43): fora da lista fixa acima; o link só aparece se houver pergunta ativa.
  const LINK_PERGUNTAS = { slug: 'perguntas', rotulo: 'Perguntas frequentes', caminho: '/perguntas' };

  // Leitura pública de cada página, lista e edição do painel e a conversão do texto puro em blocos para exibir.
  class PaginaService {

    // Dependências injetadas pelo AngularJS.
    static get $inject() {
      return ['ApiService'];
    }

    // Guarda o ApiService.
    constructor(ApiService) {
      this.api = ApiService;
      this.paginas = PAGINAS;
      this.linkPerguntas = LINK_PERGUNTAS;
    }

    // Página institucional pelo slug.
    obter(slug) {
      return this.api.get('/api/paginas?slug=' + encodeURIComponent(slug));
    }

    // Só as visíveis ao público (ligadas, com o geral ligado), na ordem fixa.
    listar() {
      return this.api.get('/api/paginas');
    }

    // Painel (admin): todas, ligadas ou não, na ordem fixa.
    listarTodas() {
      return this.api.get('/api/paginas/todas');
    }

    // Liga ou desliga a página da linha (grava na hora; texto e versão não mudam).
    ativar(pagina, ativo) {
      return this.api.post('/api/paginas/ativar', { id: pagina.id, ativo: ativo === true });
    }

    // pagina: {id, titulo, conteudo, versao (a lida)}; edita a própria página e sobe a versão. 409 se outra pessoa gravou antes.
    salvar(pagina) {
      return this.api.post('/api/paginas/salvar', {
        id: pagina.id,
        titulo: pagina.titulo,
        conteudo: pagina.conteudo,
        versao: pagina.versao
      });
    }

    // Newsletter (E55): inscrição pelo rodapé (origem 1); responde 204 sempre que os dados são válidos. 422 em email ou aceite.
    inscreverNewsletter(email) {
      return this.api.post('/api/newsletter/inscrever', { email: email, aceite: 1, origem: 1 });
    }

    // Perguntas frequentes (E43). Público: só as ativas, por ordem ([] se não há ou se as páginas da loja estão desligadas).
    listarPerguntas() {
      return this.api.get('/api/perguntas');
    }

    // Painel: todas, paginado no servidor; params {pagina, por_pagina, busca, ordem, direcao}; devolve {itens, meta}.
    listarPerguntasPagina(params) {
      return this.api.getPagina('/api/perguntas/todas', params);
    }

    // Sem id cadastra no fim da lista; com id altera a própria pergunta.
    salvarPergunta(pergunta) {
      const dados = { pergunta: pergunta.pergunta, resposta: pergunta.resposta, ativo: pergunta.ativo === true };
      if (pergunta.id) {
        dados.id = pergunta.id;
      }
      return this.api.post('/api/perguntas/salvar', dados);
    }

    // Exclui a pergunta frequente.
    removerPergunta(pergunta) {
      return this.api.post('/api/perguntas/remover', { id: pergunta.id });
    }

    // direcao: 'subir' ou 'descer' (troca com a vizinha).
    moverPergunta(pergunta, direcao) {
      return this.api.post('/api/perguntas/ordem', { id: pergunta.id, direcao: direcao });
    }

    // Texto puro em blocos [{tipo: 'subtitulo' | 'paragrafo', texto}]: linha iniciada por "## " é subtítulo; linha em branco
    // separa parágrafos; linhas seguidas formam um parágrafo (a quebra é mantida pelo CSS). Nunca vira HTML: a tela só interpola.
    blocos(conteudo) {
      const blocos = [];
      let linhas = [];
      const fechar = () => {
        if (linhas.length) {
          blocos.push({ tipo: 'paragrafo', texto: linhas.join('\n') });
          linhas = [];
        }
      };
      String(conteudo || '').replace(/\r\n?/g, '\n').split('\n').forEach((linha) => {
        if (linha.indexOf(PREFIXO_SUBTITULO) === 0) {
          fechar();
          blocos.push({ tipo: 'subtitulo', texto: linha.slice(PREFIXO_SUBTITULO.length).trim() });
        } else if (linha.trim() === '') {
          fechar();
        } else {
          linhas.push(linha.trim());
        }
      });
      fechar();
      return blocos;
    }

  }

  angular
    .module('luci.core')
    .service('PaginaService', PaginaService);
})();
