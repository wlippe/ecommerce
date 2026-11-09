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

  // Leitura pública de cada página, lista e edição do painel e a conversão do texto puro em blocos para exibir.
  class PaginaService {

    static get $inject() {
      return ['ApiService'];
    }

    constructor(ApiService) {
      this.api = ApiService;
      this.paginas = PAGINAS;
    }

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
