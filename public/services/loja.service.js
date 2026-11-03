(() => {
  'use strict';

  // Dados da loja (nome, localização, logo e cor principal). A view já chega com eles (PHP);
  // aplicar() troca a cor e a marca na página aberta depois de salvar, sem recarregar.
  const COR_PADRAO = '#e8620f';

  class LojaService {

    static get $inject() {
      return ['$document', 'ApiService', 'LOJA'];
    }

    constructor($document, ApiService, LOJA) {
      this.raiz = $document[0].documentElement;
      this.api = ApiService;
      this.marca = LOJA;
      this.corPadrao = COR_PADRAO;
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
        filtros: { busca: loja.filtroBusca, tamanho: loja.filtroTamanho, modelo: loja.filtroModelo, cor: loja.filtroCor }
      });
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
