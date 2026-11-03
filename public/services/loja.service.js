(() => {
  'use strict';

  // Dados da loja (nome, localização, logo e cor principal). A view já chega com eles (PHP);
  // aplicar() troca a cor e a marca na página aberta depois de salvar, sem recarregar.
  const COR_PADRAO = '#e8620f';

  // Modal do produto como é hoje (mesmos padrões do ModelLoja): o que aparece e as frases fixas.
  const MODAL_PADRAO = {
    imagens: true,
    preco: true,
    oferta: true,
    sku: false,
    modelo: false,
    descricao: false,
    cores: true,
    tamanhos: true,
    disponibilidade: true,
    etiqueta: true,
    aviso: true,
    botao: true,
    textoEtiqueta: 'Detalhes do produto',
    textoOferta: 'Oferta',
    textoAviso: 'Opções desabilitadas estão sem estoque no momento.',
    textoBotao: 'Consultar pelo WhatsApp'
  };

  // Campos do modal no JSON da loja: "imagens" vem como "modalImagens"; "textoAviso", como "modalTextoAviso".
  const CAMPOS_MODAL = Object.keys(MODAL_PADRAO);

  class LojaService {

    static get $inject() {
      return ['$document', '$window', 'ApiService', 'LOJA'];
    }

    constructor($document, $window, ApiService, LOJA) {
      this.$window = $window;
      this.raiz = $document[0].documentElement;
      this.api = ApiService;
      this.marca = LOJA;
      this.corPadrao = COR_PADRAO;
      this.modalPadrao = MODAL_PADRAO;
    }

    obter() {
      return this.api.get('/api/loja');
    }

    // dados: {nome, localizacao, corPrincipal, logo (File ou null), removerLogo}.
    salvar(dados) {
      const formulario = new FormData();
      formulario.append('nome', dados.nome);
      formulario.append('localizacao', dados.localizacao || '');
      formulario.append('cor_principal', dados.corPrincipal);
      if (dados.logo) {
        formulario.append('logo', dados.logo);
      } else if (dados.removerLogo) {
        formulario.append('remover_logo', '1');
      }
      return this.api.postArquivos('/api/loja/salvar', formulario);
    }

    // dados: {whatsapp (só dígitos ou null), mensagemWhatsapp, mensagemProduto}.
    salvarWhatsapp(dados) {
      return this.api.post('/api/loja/whatsapp', {
        whatsapp: dados.whatsapp || '',
        mensagem_whatsapp: dados.mensagemWhatsapp,
        mensagem_produto: dados.mensagemProduto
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
      return modal;
    }

    // modal: {imagens, preco, ... (booleanos), textoEtiqueta, textoOferta, textoAviso, textoBotao}.
    salvarModal(modal) {
      return this.api.post('/api/loja/modal', {
        imagens: modal.imagens,
        preco: modal.preco,
        oferta: modal.oferta,
        sku: modal.sku,
        modelo: modal.modelo,
        descricao: modal.descricao,
        cores: modal.cores,
        tamanhos: modal.tamanhos,
        disponibilidade: modal.disponibilidade,
        etiqueta: modal.etiqueta,
        aviso: modal.aviso,
        botao: modal.botao,
        texto_etiqueta: modal.textoEtiqueta,
        texto_oferta: modal.textoOferta,
        texto_aviso: modal.textoAviso,
        texto_botao: modal.textoBotao
      });
    }

    // filtros: {busca, tamanho, modelo, cor} (booleanos).
    salvarFiltros(filtros) {
      return this.api.post('/api/loja/filtros', filtros);
    }

    // A constante LOJA é lida pelo topo, rodapé e barra lateral: atualizar o objeto troca a marca em todos.
    aplicar(loja) {
      this.raiz.style.setProperty('--orange-d', loja.corPrincipal);
      this.raiz.style.setProperty('--orange-rgb', this.rgb(loja.corPrincipal).join(', '));
      Object.assign(this.marca, {
        nome: loja.nome,
        sigla: loja.sigla,
        logo: loja.logo,
        localizacao: loja.localizacao || '',
        whatsapp: loja.whatsapp || '',
        mensagemWhatsapp: loja.mensagemWhatsapp,
        mensagemProduto: loja.mensagemProduto,
        filtros: { busca: loja.filtroBusca, tamanho: loja.filtroTamanho, modelo: loja.filtroModelo, cor: loja.filtroCor }
      });
    }

    // Cor principal em uso na página (a do banco ou a recém-salva), lida da variável do base.css.
    corAtual() {
      const cor = this.$window.getComputedStyle(this.raiz).getPropertyValue('--orange-d').trim();
      if (/^#[0-9a-f]{6}$/i.test(cor)) {
        return cor.toLowerCase();
      }
      return COR_PADRAO;
    }

    rgb(cor) {
      return [1, 3, 5].map((inicio) => parseInt(cor.substr(inicio, 2), 16));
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

    // Sigla mostrada sem logo, igual à do servidor (ModelLoja::getSigla).
    sigla(nome) {
      return Array.from(nome || '').slice(0, 2).join('') + '.';
    }

  }

  angular
    .module('luci.core')
    .service('LojaService', LojaService);
})();
