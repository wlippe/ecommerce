(() => {
  'use strict';

  // Dados da loja (nome, texto do rodapé, logo, cor principal e fonte). A view já chega com eles (PHP);
  // aplicar() troca a cor, a fonte e a marca na página aberta depois de salvar, sem recarregar.
  const COR_PADRAO = '#e8620f';

  // Ícone da aba sem logo: a camiseta do ModelLoja::FAVICON_SVG, pintada com a cor principal.
  const FAVICON_SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><path d="M22 8 11 13 2 23l8 9 6-4v28h32V28l6 4 8-9-9-10-11-5c-2 5-6 8-10 8s-8-3-10-8z" fill="{cor}"/></svg>';

  // Mesma lista do ModelLoja::FONTES: as da web vêm do Google Fonts; as padrão já vêm instaladas no computador.
  const FONTES = [
    { nome: 'Plus Jakarta Sans', reserva: 'sans-serif', web: true },
    { nome: 'Inter', reserva: 'sans-serif', web: true },
    { nome: 'Roboto', reserva: 'sans-serif', web: true },
    { nome: 'Open Sans', reserva: 'sans-serif', web: true },
    { nome: 'Montserrat', reserva: 'sans-serif', web: true },
    { nome: 'Poppins', reserva: 'sans-serif', web: true },
    { nome: 'Nunito', reserva: 'sans-serif', web: true },
    { nome: 'Raleway', reserva: 'sans-serif', web: true },
    { nome: 'DM Sans', reserva: 'sans-serif', web: true },
    { nome: 'Playfair Display', reserva: 'serif', web: true },
    { nome: 'Arial', reserva: 'sans-serif', web: false },
    { nome: 'Helvetica', reserva: 'sans-serif', web: false },
    { nome: 'Verdana', reserva: 'sans-serif', web: false },
    { nome: 'Tahoma', reserva: 'sans-serif', web: false },
    { nome: 'Trebuchet MS', reserva: 'sans-serif', web: false },
    { nome: 'Georgia', reserva: 'serif', web: false },
    { nome: 'Times New Roman', reserva: 'serif', web: false },
    { nome: 'Garamond', reserva: 'serif', web: false },
    { nome: 'Courier New', reserva: 'monospace', web: false },
    { nome: 'Comic Sans MS', reserva: 'cursive', web: false }
  ].map((fonte) => Object.assign(fonte, { grupo: fonte.web ? 'Fontes da web' : 'Fontes padrão' }));

  const FONTE_PADRAO = 'Plus Jakarta Sans';

  // Tamanho base do texto em pixels, a mesma faixa do ModelLoja.
  const TAMANHO_FONTE = { minimo: 10, maximo: 20, padrao: 16 };

  // Modal do produto como é hoje (mesmos padrões do ModelLoja): o que aparece e as frases fixas.
  const MODAL_PADRAO = {
    imagens: true,
    preco: true,
    oferta: true,
    sku: false,
    modelagem: false,
    descricao: false,
    cores: true,
    tamanhos: true,
    etiqueta: true,
    informativo: true,
    botao: true,
    textoEtiqueta: 'Detalhes do produto',
    textoOferta: 'Oferta',
    textoInformativo: 'Opções desabilitadas estão sem estoque no momento.',
    textoBotao: 'Consultar pelo WhatsApp',
    mensagemProduto: 'Olá! Tenho interesse no produto {produto}, cor {cor}, tamanho {tamanho}.'
  };

  // Card do produto no catálogo (mesmos padrões do ModelLoja): ligado só o que o card já mostrava.
  const CARD_PADRAO = {
    preco: true,
    desconto: true,
    selo: true,
    cores: true,
    tamanhos: true,
    modelagem: false,
    sku: false,
    descricao: false,
    oferta: false,
    segundaImagem: false,
    ultimas: false,
    textoOferta: 'Oferta',
    posicaoOferta: 'superior-esquerdo'
  };

  // Campos sim/não do card; no JSON da loja vêm com o prefixo "card" ("preco" vem como "cardPreco").
  const CAMPOS_CARD = Object.keys(CARD_PADRAO).filter((campo) => typeof CARD_PADRAO[campo] === 'boolean');

  // Cantos da imagem onde o selo de oferta pode ficar (os mesmos do ModelLoja::POSICOES_OFERTA).
  const POSICOES_OFERTA = [
    { valor: 'superior-esquerdo', rotulo: 'Superior esquerdo', icone: 'bi-arrow-up-left' },
    { valor: 'superior-direito', rotulo: 'Superior direito', icone: 'bi-arrow-up-right' },
    { valor: 'inferior-esquerdo', rotulo: 'Inferior esquerdo', icone: 'bi-arrow-down-left' },
    { valor: 'inferior-direito', rotulo: 'Inferior direito', icone: 'bi-arrow-down-right' }
  ];

  // Variáveis da mensagem do botão do WhatsApp, trocadas pelos dados do produto consultado.
  const VARIAVEIS_MENSAGEM = [
    { campo: 'produto', variavel: '{produto}', descricao: 'nome do produto' },
    { campo: 'cor', variavel: '{cor}', descricao: 'cor escolhida' },
    { campo: 'tamanho', variavel: '{tamanho}', descricao: 'tamanho escolhido' },
    { campo: 'modelagem', variavel: '{modelagem}', descricao: 'modelagem' }
  ];

  // Campos do modal no JSON da loja: "imagens" vem como "modalImagens"; "textoInformativo", como "modalTextoInformativo".
  // A mensagem do WhatsApp vem como "mensagemProduto".
  const CAMPOS_MODAL = Object.keys(MODAL_PADRAO).filter((campo) => campo !== 'mensagemProduto');

  class LojaService {

    // Dependências injetadas pelo AngularJS.
    static get $inject() {
      return ['$document', '$window', 'ApiService', 'LOJA'];
    }

    // Guarda o $document, o $window, o ApiService e a constante LOJA.
    constructor($document, $window, ApiService, LOJA) {
      this.$window = $window;
      this.documento = $document[0];
      this.raiz = $document[0].documentElement;
      this.fontes = FONTES;
      this.fontePadrao = FONTE_PADRAO;
      this.tamanhoFonte = TAMANHO_FONTE;
      this.api = ApiService;
      this.marca = LOJA;
      this.corPadrao = COR_PADRAO;
      this.modalPadrao = MODAL_PADRAO;
      this.cardPadrao = CARD_PADRAO;
      this.posicoesOferta = POSICOES_OFERTA;
      this.variaveisMensagem = VARIAVEIS_MENSAGEM;
    }

    // Público: sem os dados legais ocultos.
    obter() {
      return this.api.get('/api/loja');
    }

    // Painel (admin): os dados completos, inclusive os ocultos, para editar; traz também o liga/desliga geral das páginas.
    obterCompleta() {
      return this.api.get('/api/loja/completa');
    }

    // Liga ou desliga todas as páginas institucionais de uma vez; devolve a loja completa.
    salvarPaginas(ativo) {
      return this.api.post('/api/loja/paginas', { ativo: ativo === true });
    }

    // dados: {nome, sigla (vazia = automática), textoRodape, corPrincipal, fonte, tamanhoFonte, logo (File ou null), removerLogo}.
    salvar(dados) {
      const formulario = new FormData();
      formulario.append('nome', dados.nome);
      formulario.append('sigla', dados.sigla || '');
      formulario.append('texto_rodape', dados.textoRodape || '');
      formulario.append('cor_principal', dados.corPrincipal);
      ['Pagina', 'Cards'].forEach((fundo) => {
        formulario.append('cor_' + fundo.toLowerCase(), dados['cor' + fundo]);
        formulario.append('seguir_' + fundo.toLowerCase(), dados['seguir' + fundo] ? '1' : '0');
        formulario.append('percentual_' + fundo.toLowerCase(), String(dados['percentual' + fundo]));
      });
      formulario.append('fonte', dados.fonte);
      formulario.append('tamanho_fonte', String(dados.tamanhoFonte));
      if (dados.logo) {
        formulario.append('logo', dados.logo);
      } else if (dados.removerLogo) {
        formulario.append('remover_logo', '1');
      }
      return this.api.postArquivos('/api/loja/salvar', formulario);
    }

    // dados: {whatsapp (só dígitos ou null), instagram (sem "@" ou null), mensagemFlutuante, mensagemProduto}.
    salvarRedes(dados) {
      return this.api.post('/api/loja/redes', {
        whatsapp: dados.whatsapp || '',
        instagram: dados.instagram || '',
        mensagem_flutuante: dados.mensagemFlutuante,
        mensagem_produto: dados.mensagemProduto
      });
    }

    // dados: {razaoSocial, documento (só dígitos), cep, logradouro, numero, complemento, bairro, cidade, uf, emailContato,
    // telefoneContato (só dígitos); vazio vira nulo no servidor; legais e legaisXxx: sim/não de exibição (o geral e cada item)}.
    salvarLegais(dados) {
      return this.api.post('/api/loja/legais', {
        razao_social: dados.razaoSocial || '',
        documento: dados.documento || '',
        cep: dados.cep || '',
        logradouro: dados.logradouro || '',
        numero: dados.numero || '',
        complemento: dados.complemento || '',
        bairro: dados.bairro || '',
        cidade: dados.cidade || '',
        uf: dados.uf || '',
        email_contato: dados.emailContato || '',
        telefone_contato: dados.telefoneContato || '',
        legais: dados.legais,
        legais_razao_social: dados.legaisRazaoSocial,
        legais_documento: dados.legaisDocumento,
        legais_endereco: dados.legaisEndereco,
        legais_email: dados.legaisEmail,
        legais_telefone: dados.legaisTelefone
      });
    }

    // Configuração do modal do produto a partir da loja (API); campo ausente fica com o padrão.
    modal(loja) {
      const modal = Object.assign({}, MODAL_PADRAO);
      CAMPOS_MODAL.forEach((campo) => {
        const valor = (loja || {})['modal' + campo.charAt(0).toUpperCase() + campo.slice(1)];
        if (valor !== undefined && valor !== null) {
          modal[campo] = valor;
        }
      });
      if (loja && loja.mensagemProduto) {
        modal.mensagemProduto = loja.mensagemProduto;
      }
      return modal;
    }

    // Configuração do card a partir da loja (API); campo ausente fica com o padrão.
    card(loja) {
      const card = Object.assign({}, CARD_PADRAO);
      CAMPOS_CARD.concat(['textoOferta', 'posicaoOferta']).forEach((campo) => {
        const valor = (loja || {})['card' + campo.charAt(0).toUpperCase() + campo.slice(1)];
        if (valor !== undefined && valor !== null) {
          card[campo] = valor;
        }
      });
      return card;
    }

    // Configuração do card escrita pela view na meta "loja" (constante LOJA), para o catálogo já abrir certo.
    cardDaPagina() {
      const pagina = this.marca.card || {};
      const card = Object.assign({}, CARD_PADRAO);
      if (Array.isArray(pagina.ligados)) {
        CAMPOS_CARD.forEach((campo) => {
          card[campo] = pagina.ligados.indexOf(campo) > -1;
        });
      }
      if (pagina.textoOferta) {
        card.textoOferta = pagina.textoOferta;
      }
      if (POSICOES_OFERTA.some((posicao) => posicao.valor === pagina.posicaoOferta)) {
        card.posicaoOferta = pagina.posicaoOferta;
      }
      return card;
    }

    // card: {preco, desconto, ... (booleanos), textoOferta, posicaoOferta}.
    salvarCard(card) {
      return this.api.post('/api/loja/card', {
        preco: card.preco,
        desconto: card.desconto,
        selo: card.selo,
        cores: card.cores,
        tamanhos: card.tamanhos,
        modelagem: card.modelagem,
        sku: card.sku,
        descricao: card.descricao,
        oferta: card.oferta,
        segunda_imagem: card.segundaImagem,
        ultimas: card.ultimas,
        texto_oferta: card.textoOferta,
        posicao_oferta: card.posicaoOferta
      });
    }

    // Mensagem do botão do WhatsApp do modal. valores: {produto, cor, tamanho, modelagem} (null quando não há).
    // Cada variável vira o valor; o trecho entre vírgulas com variável sem valor some ("cor {cor}" sem cor escolhida).
    // Frase antiga sem nenhuma variável recebe nome, cor e tamanho no fim, como antes.
    montarMensagemProduto(frase, valores) {
      let texto = (frase || MODAL_PADRAO.mensagemProduto).trim();
      const usadas = VARIAVEIS_MENSAGEM.filter((item) => texto.indexOf(item.variavel) > -1);
      if (!usadas.length) {
        texto = texto.replace(/[.!?]+$/, '') + ' {produto}, cor {cor}, tamanho {tamanho}.';
      }
      const final = (texto.match(/[.!?]+$/) || [''])[0];
      const trechos = texto.slice(0, texto.length - final.length).split(',').filter((trecho) => {
        return VARIAVEIS_MENSAGEM.every((item) => trecho.indexOf(item.variavel) === -1 || !!valores[item.campo]);
      });
      let resultado = trechos.join(',').trim();
      VARIAVEIS_MENSAGEM.forEach((item) => {
        resultado = resultado.split(item.variavel).join(valores[item.campo] || '');
      });
      return resultado + (final || '.');
    }

    // modal: {imagens, preco, ... (booleanos), textoEtiqueta, textoOferta, textoInformativo, textoBotao}.
    salvarModal(modal) {
      return this.api.post('/api/loja/modal', {
        imagens: modal.imagens,
        preco: modal.preco,
        oferta: modal.oferta,
        sku: modal.sku,
        modelagem: modal.modelagem,
        descricao: modal.descricao,
        cores: modal.cores,
        tamanhos: modal.tamanhos,
        etiqueta: modal.etiqueta,
        informativo: modal.informativo,
        botao: modal.botao,
        texto_etiqueta: modal.textoEtiqueta,
        texto_oferta: modal.textoOferta,
        texto_informativo: modal.textoInformativo,
        texto_botao: modal.textoBotao
      });
    }

    // filtros: {busca, tamanho, modelagem, categoria, cor, ordem, preco} (booleanos).
    salvarFiltros(filtros) {
      return this.api.post('/api/loja/filtros', filtros);
    }

    // A constante LOJA é lida pelo topo, rodapé e barra lateral: atualizar o objeto troca a marca em todos.
    aplicar(loja) {
      this.raiz.style.setProperty('--orange-d', loja.corPrincipal);
      this.raiz.style.setProperty('--orange-rgb', this.rgb(loja.corPrincipal).join(', '));
      this.raiz.style.setProperty('--bg', this.fundo(loja.corPrincipal, loja.corPagina, loja.seguirPagina, loja.percentualPagina));
      this.raiz.style.setProperty('--surface', this.fundo(loja.corPrincipal, loja.corCards, loja.seguirCards, loja.percentualCards));
      this.carregarFonte(loja.fonte);
      this.raiz.style.setProperty('--fonte', this.familia(loja.fonte));
      this.raiz.style.fontSize = loja.tamanhoFonte + 'px';
      const icone = this.documento.querySelector('link[rel="icon"]');
      if (icone) {
        icone.href = loja.logo || 'data:image/svg+xml,' + encodeURIComponent(FAVICON_SVG.replace('{cor}', loja.corPrincipal));
      }
      Object.assign(this.marca, {
        nome: loja.nome,
        sigla: loja.sigla,
        logo: loja.logo,
        textoRodape: loja.textoRodape || '',
        whatsapp: loja.whatsapp || '',
        instagram: loja.instagram || '',
        razaoSocial: loja.razaoSocial || '',
        documento: loja.documentoFormatado || '',
        endereco: loja.enderecoLegal || '',
        emailContato: loja.emailContato || '',
        telefoneContato: loja.telefoneContatoFormatado || '',
        mensagemFlutuante: loja.mensagemFlutuante,
        filtros: { busca: loja.filtroBusca, tamanho: loja.filtroTamanho, modelagem: loja.filtroModelagem, categoria: loja.filtroCategoria, cor: loja.filtroCor, ordem: loja.filtroOrdem, preco: loja.filtroPreco }
      });
    }

    // Família CSS da fonte (nome + reserva genérica); fonte fora da lista vira a padrão.
    familia(nome) {
      const fonte = FONTES.find((item) => item.nome === nome) || FONTES.find((item) => item.nome === FONTE_PADRAO);
      return '"' + fonte.nome + '", ' + fonte.reserva;
    }

    // Fontes da web são baixadas do Google Fonts uma vez só (prévia e página depois de salvar); as padrão já existem.
    carregarFonte(nome) {
      const fonte = FONTES.find((item) => item.nome === nome);
      if (!fonte || !fonte.web) {
        return;
      }
      const id = 'fonte-' + fonte.nome.replace(/ /g, '-').toLowerCase();
      if (this.documento.getElementById(id)) {
        return;
      }
      const link = this.documento.createElement('link');
      link.id = id;
      link.rel = 'stylesheet';
      link.href = 'https://fonts.googleapis.com/css2?family=' + fonte.nome.replace(/ /g, '+') + ':wght@400;500;600;700;800&display=swap';
      this.documento.head.appendChild(link);
    }

    // Cor principal em uso na página (a do banco ou a recém-salva), lida da variável do base.css.
    corAtual() {
      const cor = this.$window.getComputedStyle(this.raiz).getPropertyValue('--orange-d').trim();
      if (/^#[0-9a-f]{6}$/i.test(cor)) {
        return cor.toLowerCase();
      }
      return COR_PADRAO;
    }

    // Mistura a cor com branco: o percentual (0 a 100) é da cor, como o color-mix do CSS (igual ao CorUtils do servidor).
    misturar(cor, percentual) {
      const fracao = Math.max(0, Math.min(100, Number(percentual) || 0)) / 100;
      return '#' + this.rgb(cor).map((canal) => {
        return Math.round(canal * fracao + 255 * (1 - fracao)).toString(16).padStart(2, '0');
      }).join('');
    }

    // Cor final de um fundo (ou de uma cor do banner): a principal misturada com branco ou a cor fixa.
    fundo(corPrincipal, cor, seguir, percentual) {
      if (seguir) {
        return this.misturar(corPrincipal, percentual);
      }
      return cor;
    }

    // Converte #rrggbb em [r, g, b].
    rgb(cor) {
      return [1, 3, 5].map((inicio) => parseInt(cor.substr(inicio, 2), 16));
    }

    // Home configurável (E42), painel: todas as seções (com idsProdutos), cadastro/edição, exclusão e troca de posição.
    listarSecoes() {
      return this.api.get('/api/secoes/todas');
    }

    // Sem id cadastra no fim da lista; com id altera a própria seção. produtos (ids em ordem) só vai no tipo manual.
    salvarSecao(secao) {
      const dados = { titulo: secao.titulo, tipo: secao.tipo, limite: secao.limite, ativo: secao.ativo === true };
      if (secao.id) {
        dados.id = secao.id;
      }
      if (secao.tipo === 4) {
        dados.produtos = secao.produtos;
      }
      return this.api.post('/api/secoes/salvar', dados);
    }

    // Exclui a seção da home.
    removerSecao(secao) {
      return this.api.post('/api/secoes/remover', { id: secao.id });
    }

    // direcao: subir ou descer.
    moverSecao(secao, direcao) {
      return this.api.post('/api/secoes/ordem', { id: secao.id, direcao: direcao });
    }

    // Cor clara demais deixa o texto branco dos botões ilegível (contraste WCAG menor que 3 com o branco).
    isClara(cor) {
      const canais = this.rgb(cor).map((valor) => {
        const c = valor / 255;
        if (c <= 0.03928) {
          return c / 12.92;
        }
        return Math.pow((c + 0.055) / 1.055, 2.4);
      });
      const luminancia = 0.2126 * canais[0] + 0.7152 * canais[1] + 0.0722 * canais[2];
      return 1.05 / (luminancia + 0.05) < 3;
    }

    // Sigla automática (sem sigla cadastrada), igual à do servidor (ModelLoja::getSigla).
    sigla(nome) {
      return Array.from(nome || '').slice(0, 2).join('') + '.';
    }

  }

  angular
    .module('luci.core')
    .service('LojaService', LojaService);
})();
