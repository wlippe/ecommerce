(() => {
  'use strict';

  // Vitrine pública: produtos publicados, filtros e estoque por cor e tamanho.
  class CatalogoService {

    // Dependências injetadas pelo AngularJS.
    static get $inject() {
      return ['ApiService'];
    }

    // Guarda o ApiService.
    constructor(ApiService) {
      this.api = ApiService;
      this.ordens = [
        { valor: '', rotulo: 'Relevância' },
        { valor: 'menor-preco', rotulo: 'Menor preço' },
        { valor: 'maior-preco', rotulo: 'Maior preço' },
        { valor: 'novidades', rotulo: 'Novidades' },
        { valor: 'nome', rotulo: 'Nome (A–Z)' }
      ];
    }

    // Produtos publicados da vitrine.
    listar() {
      return this.api.get('/api/catalogo/produtos').then((lista) => lista || []);
    }

    // Seções da home (E42): as ativas na ordem da loja, cada uma com os produtos (mesmo formato da lista), sem as vazias.
    secoes() {
      return this.api.get('/api/secoes').then((lista) => lista || []);
    }
    // Um produto publicado (página do produto); rascunho, arquivado ou inexistente voltam como 404.
    obter(id) {
      return this.api.get('/api/catalogo/produto?id=' + encodeURIComponent(id));
    }

    // Nomes dos tamanhos, na ordem do cadastro.
    tamanhos() {
      return this.api.get('/api/tamanhos').then((lista) => (lista || []).map((tamanho) => tamanho.nome));
    }

    // Categorias ativas, na ordem do cadastro (a rota pública só devolve as ativas).
    categorias() {
      return this.api.get('/api/categorias').then((lista) => (lista || []).map((categoria) => categoria.nome));
    }

    // Texto em minúsculas para comparar.
    normalizar(texto) {
      return String(texto).toLocaleLowerCase('pt-BR');
    }

    // Diz se o produto está em promoção.
    ehPromocao(produto) {
      return !!(produto.precoPromocional && produto.precoPromocional > 0);
    }

    // Preço cobrado: o promocional, se houver, senão o normal.
    precoEfetivo(produto) {
      if (this.ehPromocao(produto)) {
        return produto.precoPromocional;
      }
      return produto.preco;
    }

    // Estoque disponível da cor, somando os tamanhos.
    estoqueCor(cor) {
      return Object.keys(cor.estoque).reduce((soma, tamanho) => soma + cor.estoque[tamanho], 0);
    }

    // Estoque disponível do produto, somando as cores.
    estoqueTotal(produto) {
      return produto.cores.reduce((soma, cor) => soma + this.estoqueCor(cor), 0);
    }

    // Diz se alguma cor do produto tem estoque desse tamanho.
    temTamanho(produto, tamanho) {
      return produto.cores.some((cor) => (cor.estoque[tamanho] || 0) > 0);
    }

    // Cores que têm estoque na vitrine, sem repetir.
    coresDoCatalogo(lista) {
      const vistas = {};
      const resultado = [];
      lista.forEach((produto) => {
        produto.cores.forEach((cor) => {
          if (this.estoqueCor(cor) > 0 && !vistas[cor.nome]) {
            vistas[cor.nome] = true;
            resultado.push({ nome: cor.nome, hex: cor.hex });
          }
        });
      });
      return resultado;
    }

    // Modelagens dos produtos com estoque, em ordem alfabética (produto sem modelagem fica de fora).
    // Tamanhos que o produto tem (grade); sem grade na resposta, todos os cadastrados.
    gradeDoProduto(produto, todos) {
      if (produto && Array.isArray(produto.tamanhos)) {
        return produto.tamanhos;
      }
      return todos || [];
    }

    // Tamanhos do filtro da vitrine: só os que aparecem na grade de algum produto, na ordem dos cadastrados.
    tamanhosDoCatalogo(lista, todos) {
      const vistos = {};
      lista.forEach((produto) => {
        this.gradeDoProduto(produto, todos).forEach((nome) => {
          vistos[nome] = true;
        });
      });
      return (todos || []).filter((nome) => vistos[nome]);
    }

    // Modelagens dos produtos da vitrine, sem repetir.
    modelagensDoCatalogo(lista) {
      const vistos = {};
      lista.forEach((produto) => {
        if (produto.modelagem && this.estoqueTotal(produto) > 0) {
          vistos[produto.modelagem] = true;
        }
      });
      return Object.keys(vistos).sort((a, b) => a.localeCompare(b, 'pt-BR'));
    }

    // Categorias do filtro: as ativas (ordem do cadastro) que têm algum produto com estoque na vitrine.
    categoriasDoCatalogo(lista, ativas) {
      const vistas = {};
      lista.forEach((produto) => {
        if (produto.categoria && this.estoqueTotal(produto) > 0) {
          vistas[produto.categoria] = true;
        }
      });
      return (ativas || []).filter((nome) => vistas[nome]);
    }

    // Cores do produto que batem com as escolhidas no filtro.
    coresCorrespondentes(produto, filtros) {
      const cores = (filtros && filtros.cores) || [];
      const tamanho = (filtros && filtros.tamanho) || '';
      return produto.cores.filter((cor) => {
        return this.estoqueCor(cor) > 0 &&
          (cores.length === 0 || cores.indexOf(cor.nome) > -1) &&
          (!tamanho || (cor.estoque[tamanho] || 0) > 0);
      });
    }

    // Minúsculas e sem acento: "Camiseta Básica" casa com "basica".
    semAcento(texto) {
      return String(texto || '').normalize('NFD').replace(/\p{M}/gu, '').toLocaleLowerCase('pt-BR');
    }

    // Aplica busca e filtros da vitrine (termo, cores, tamanho, modelagem, categoria e preço máximo).
    filtrar(lista, filtros) {
      const termo = this.semAcento((filtros.termo || '').trim());
      const modelagem = filtros.modelagem || '';
      const categoria = filtros.categoria || '';
      const precoMax = filtros.precoMax;
      const resultado = lista.filter((produto) => {
        if (this.estoqueTotal(produto) <= 0) {
          return false;
        }
        if (modelagem && produto.modelagem !== modelagem) {
          return false;
        }
        if (categoria && produto.categoria !== categoria) {
          return false;
        }
        const preco = this.precoEfetivo(produto);
        if (typeof precoMax === 'number' && preco > precoMax) {
          return false;
        }
        const texto = this.semAcento([produto.nome, produto.sku, produto.descricao, ...produto.cores.map((cor) => cor.nome)].join(' '));
        return (!termo || texto.includes(termo)) && this.coresCorrespondentes(produto, filtros).length > 0;
      });
      return this.ordenar(resultado, filtros.ordem);
    }

    // Ordem '' (relevância) mantém a da lista; as outras usam o preço efetivo, o id (maior = mais novo) ou o nome.
    ordenar(lista, ordem) {
      const copia = lista.slice();
      if (ordem === 'menor-preco') {
        return copia.sort((a, b) => this.precoEfetivo(a) - this.precoEfetivo(b));
      }
      if (ordem === 'maior-preco') {
        return copia.sort((a, b) => this.precoEfetivo(b) - this.precoEfetivo(a));
      }
      if (ordem === 'novidades') {
        return copia.sort((a, b) => b.id - a.id);
      }
      if (ordem === 'nome') {
        return copia.sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'));
      }
      return copia;
    }

    // Filtros sem nenhuma escolha.
    filtrosVazios() {
      return { termo: '', cores: [], tamanho: '', modelagem: '', categoria: '', precoMax: null, ordem: '' };
    }

    // Algum filtro ligado (a ordenação não conta: não tira produto da lista).
    temFiltroAtivo(filtros) {
      return !!((filtros.termo || '').trim() || filtros.cores.length || filtros.tamanho || filtros.modelagem || filtros.categoria
        || typeof filtros.precoMax === 'number');
    }

    // Lê o preço máximo da URL; texto inválido vira null.
    lerPreco(texto) {
      if (texto === null || !/^\d{1,7}(\.\d{1,2})?$/.test(texto)) {
        return null;
      }
      return Number(texto);
    }

    // Filtros e página do endereço (?busca=&categoria=&modelagem=&cor=&tamanho=&preco_max=&ordem=&pagina=);
    // o que for inválido é ignorado. Os nomes de categoria, modelagem, cor e tamanho são conferidos depois, com as opções carregadas.
    lerUrl(consulta) {
      const params = new URLSearchParams(consulta || '');
      const filtros = this.filtrosVazios();
      filtros.termo = (params.get('busca') || '').trim().slice(0, 100);
      filtros.categoria = (params.get('categoria') || '').slice(0, 100);
      filtros.modelagem = (params.get('modelagem') || '').slice(0, 100);
      filtros.tamanho = (params.get('tamanho') || '').slice(0, 20);
      filtros.cores = params.getAll('cor').slice(0, 20);
      filtros.precoMax = this.lerPreco(params.get('preco_max'));
      const ordem = params.get('ordem');
      if (this.ordens.some((opcao) => opcao.valor === ordem)) {
        filtros.ordem = ordem;
      }
      const pagina = parseInt(params.get('pagina'), 10);
      return { filtros: filtros, pagina: pagina > 0 ? pagina : 1 };
    }

    // Tira dos filtros o que não existe nas opções carregadas (link antigo ou digitado à mão).
    conferirOpcoes(filtros, opcoes) {
      const conferido = Object.assign({}, filtros);
      if (conferido.categoria && opcoes.categorias.indexOf(conferido.categoria) === -1) {
        conferido.categoria = '';
      }
      if (conferido.modelagem && opcoes.modelagens.indexOf(conferido.modelagem) === -1) {
        conferido.modelagem = '';
      }
      if (conferido.tamanho && opcoes.tamanhos.indexOf(conferido.tamanho) === -1) {
        conferido.tamanho = '';
      }
      conferido.cores = conferido.cores.filter((nome) => opcoes.cores.indexOf(nome) > -1);
      return conferido;
    }

    // Query string do estado atual, só com o que foge do padrão ('' quando não há nada).
    montarUrl(filtros, pagina) {
      const params = new URLSearchParams();
      const termo = (filtros.termo || '').trim();
      if (termo) {
        params.set('busca', termo);
      }
      if (filtros.categoria) {
        params.set('categoria', filtros.categoria);
      }
      if (filtros.modelagem) {
        params.set('modelagem', filtros.modelagem);
      }
      filtros.cores.forEach((nome) => params.append('cor', nome));
      if (filtros.tamanho) {
        params.set('tamanho', filtros.tamanho);
      }
      if (typeof filtros.precoMax === 'number') {
        params.set('preco_max', filtros.precoMax.toFixed(2));
      }
      if (filtros.ordem) {
        params.set('ordem', filtros.ordem);
      }
      if (pagina > 1) {
        params.set('pagina', String(pagina));
      }
      return params.toString();
    }

    // Menor e maior preço efetivo da vitrine (só produtos com estoque), em reais inteiros para a barra; null se não há o que escolher.
    faixaPreco(lista) {
      const precos = lista.filter((produto) => this.estoqueTotal(produto) > 0).map((produto) => this.precoEfetivo(produto));
      if (!precos.length) {
        return null;
      }
      const faixa = { min: Math.floor(Math.min(...precos)), max: Math.ceil(Math.max(...precos)) };
      if (faixa.max <= faixa.min) {
        return null;
      }
      return faixa;
    }

    // Produtos para sugerir quando a busca não acha nada, fora os já filtrados.
    sugestoes(lista, filtrados, maximo) {
      const ids = filtrados.map((produto) => produto.id);
      return lista
        .filter((produto) => this.estoqueTotal(produto) > 0 && ids.indexOf(produto.id) === -1)
        .slice(0, maximo);
    }

  }

  angular
    .module('luci.core')
    .service('CatalogoService', CatalogoService);
})();
