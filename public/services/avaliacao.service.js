(() => {
  'use strict';

  // Avaliações dos produtos (E54; funcionalidade isolada). Serviço próprio, e não o CatalogoService ou o PedidoService, porque serve a
  // três telas (página do produto, detalhe do pedido e painel) e sai inteiro junto com a funcionalidade. Público: lista das
  // aprovadas. Cliente: salvar (multipart) a avaliação de um item entregue. Painel: lista paginada, detalhe, moderar e responder.
  // Só interpola texto: comentário, motivo e resposta nunca viram HTML.
  const SITUACOES = { 1: 'low', 2: 'ok', 3: 'out' };
  const NOTAS = ['Péssimo', 'Ruim', 'Regular', 'Bom', 'Ótimo'];

  class AvaliacaoService {

    // Dependências injetadas pelo AngularJS.
    static get $inject() {
      return ['ApiService'];
    }

    // Guarda o ApiService.
    constructor(ApiService) {
      this.api = ApiService;
      this.limiteComentario = 1000;
      this.limiteMotivo = 300;
      this.limiteResposta = 1000;
      this.maximoFotos = 3;
      this.limitePergunta = 500;
      this.notas = [1, 2, 3, 4, 5];
    }

    // Loja: as aprovadas do produto, da mais recente (10 por página); devolve {itens, meta}.
    listarPublicas(idProduto, pagina) {
      return this.api.getPagina('/api/avaliacoes', { id_produto: idProduto, pagina: pagina });
    }

    // Cliente: dados {id_item, id?, nota, comentario?, manter?: [ids das fotos que continuam]} e as fotos novas (arquivos).
    // Sem id cadastra; com id corrige a própria avaliação (volta para a análise). Devolve a avaliação.
    salvar(dados, fotos) {
      const formulario = new FormData();
      Object.keys(dados || {}).forEach((chave) => {
        const valor = dados[chave];
        if (Array.isArray(valor)) {
          valor.forEach((item) => formulario.append(chave + '[]', item));
        } else if (valor !== null && valor !== undefined && valor !== '') {
          formulario.append(chave, valor);
        }
      });
      (fotos || []).forEach((foto) => formulario.append('fotos[]', foto));
      return this.api.postArquivos('/api/avaliacoes/salvar', formulario);
    }

    // Painel: params {situacao ('1', '2', '3' ou 'todas'), pagina, por_pagina, busca, ordem, direcao}; devolve {itens, meta}.
    listarPagina(params) {
      return this.api.getPagina('/api/avaliacoes/todas', params);
    }

    // Detalhe de uma avaliação (loja).
    detalhe(id) {
      return this.api.get('/api/avaliacoes/detalhe?id=' + encodeURIComponent(id));
    }

    // acao: 'aprovar' ou 'recusar' (esta com o motivo, obrigatório); atualizadoEm = o do detalhe lido (409 se o cliente editou). Devolve o detalhe atualizado.
    moderar(id, acao, motivo, atualizadoEm) {
      return this.api.post('/api/avaliacoes/moderar', { id: id, acao: acao, motivo: motivo || null, atualizado_em: atualizadoEm });
    }

    // Resposta pública da loja (vazia apaga). Devolve o detalhe atualizado.
    responder(id, resposta) {
      return this.api.post('/api/avaliacoes/responder', { id: id, resposta: resposta || null });
    }

    // Cinco classes de ícone das estrelas de uma média: cheia, meia (a partir de 0,25 do arredondamento em meios) ou vazia.
    estrelas(valor) {
      const meios = Math.round((Number(valor) || 0) * 2);
      const lista = [];
      for (let i = 1; i <= 5; i++) {
        if (meios >= i * 2) {
          lista.push('bi-star-fill');
        } else if (meios === i * 2 - 1) {
          lista.push('bi-star-half');
        } else {
          lista.push('bi-star');
        }
      }
      return lista;
    }

    // Média com vírgula e uma casa (4,5).
    formatarMedia(media) {
      return (Number(media) || 0).toFixed(1).replace('.', ',');
    }

    // E58 (dúvidas sobre o produto; mesmo serviço da avaliação para não criar outro): as publicadas do produto, 5 por página;
    // devolve {itens, meta}.
    listarDuvidas(idProduto, pagina) {
      return this.api.getPagina('/api/duvidas', { id_produto: idProduto, pagina: pagina });
    }

    // E58, cliente: as dúvidas do próprio cliente naquele produto (qualquer situação).
    minhasDuvidas(idProduto) {
      return this.api.get('/api/duvidas/minhas?id_produto=' + encodeURIComponent(idProduto));
    }

    // E58, cliente: pergunta (5 a 500 caracteres); devolve a dúvida criada, pendente.
    perguntar(idProduto, pergunta) {
      return this.api.post('/api/duvidas/perguntar', { id_produto: idProduto, pergunta: pergunta });
    }

    // E58, painel: params {situacao ('1', '2', '3' ou 'todas'), pagina, por_pagina, busca, ordem, direcao}; devolve {itens, meta}.
    listarDuvidasPainel(params) {
      return this.api.getPagina('/api/duvidas/painel', params);
    }

    // Detalhe de uma dúvida no painel.
    detalharDuvidaPainel(id) {
      return this.api.get('/api/duvidas/painel/detalhe?id=' + encodeURIComponent(id));
    }

    // Publica a resposta (1 a 1000 caracteres); a primeira publicação avisa o cliente por e-mail. Devolve o detalhe atualizado.
    responderDuvida(id, resposta) {
      return this.api.post('/api/duvidas/painel/responder', { id: id, resposta: resposta });
    }

    // Tira a dúvida da loja (recusada). Devolve o detalhe atualizado.
    recusarDuvida(id) {
      return this.api.post('/api/duvidas/painel/recusar', { id: id });
    }

    // Texto da nota de 1 a 5.
    rotuloNota(nota) {
      return NOTAS[nota - 1] || '';
    }

    // Classe do selo da situação da avaliação.
    classeSituacao(situacao) {
      return SITUACOES[situacao] || 'out';
    }

  }

  angular
    .module('luci.core')
    .service('AvaliacaoService', AvaliacaoService);
})();
