(() => {
  'use strict';

  const FOTO = 'https://images.unsplash.com/';
  const LIMITE_ESTOQUE_BAIXO = 5;

  const PRODUTOS = [
    {
      id: 1,
      name: 'Camiseta Essencial',
      sku: 'CAM-001',
      color: 'Off-white',
      category: 'Básicas',
      price: 69.90,
      stock: 24,
      image: FOTO + 'photo-1521572163474-6864f9cf17ab?auto=format&fit=crop&w=100&q=80'
    },
    {
      id: 2,
      name: 'T-shirt Minimal',
      sku: 'CAM-002',
      color: 'Preto',
      category: 'Minimalistas',
      price: 79.90,
      stock: 3,
      image: FOTO + 'photo-1503341504253-dff4815485f1?auto=format&fit=crop&w=100&q=80'
    },
    {
      id: 3,
      name: 'Camiseta Urban',
      sku: 'CAM-003',
      color: 'Cinza',
      category: 'Estampadas',
      price: 89.90,
      stock: 0,
      image: FOTO + 'photo-1576566588028-4147f3842f27?auto=format&fit=crop&w=100&q=80'
    },
    {
      id: 4,
      name: 'Camiseta Relax',
      sku: 'CAM-004',
      color: 'Areia',
      category: 'Casual',
      price: 74.90,
      stock: 18,
      image: FOTO + 'photo-1562157873-818bc0726f68?auto=format&fit=crop&w=100&q=80'
    }
  ];

  const VARIACOES = [
    { id: 1, name: 'Camiseta Essencial', sku: 'CAM-001', color: 'Off-white', size: 'P', qty: 8 },
    { id: 2, name: 'Camiseta Essencial', sku: 'CAM-001', color: 'Off-white', size: 'M', qty: 10 },
    { id: 3, name: 'Camiseta Essencial', sku: 'CAM-001', color: 'Off-white', size: 'GG', qty: 3 },
    { id: 4, name: 'T-shirt Minimal', sku: 'CAM-002', color: 'Preto', size: 'G', qty: 2 },
    { id: 5, name: 'Camiseta Urban', sku: 'CAM-003', color: 'Cinza', size: 'M', qty: 0 }
  ];

  const CORES = [
    { name: 'Off-white', hex: '#f2eee5' },
    { name: 'Preto', hex: '#222222' },
    { name: 'Cinza', hex: '#999999' },
    { name: 'Verde', hex: '#687a61' }
  ];

  const RESUMO = { produtos: 48, unidades: 326, baixo: 5, semEstoque: 2 };

  const RESUMO_ESTOQUE = { unidades: 326, variacoesBaixas: 8, variacoesSem: 4, limite: LIMITE_ESTOQUE_BAIXO };

  const ALERTAS = {
    total: 7,
    itens: [
      { tipo: 'danger', nome: 'Camiseta Urban', detalhe: 'CAM-003 · Cinza', quantidade: 0 },
      { tipo: 'warn', nome: 'T-shirt Minimal', detalhe: 'CAM-002 · Preto', quantidade: 3 },
      { tipo: 'warn', nome: 'Camiseta Básica', detalhe: 'CAM-009 · Verde', quantidade: 4 }
    ]
  };

  class AdminService {

    static get $inject() {
      return ['CATALOGO_CONFIG'];
    }

    constructor(config) {
      this.config = config;
    }

    produtos() {
      return this.comSituacao(PRODUTOS, 'stock');
    }

    variacoes() {
      return this.comSituacao(VARIACOES, 'qty');
    }

    tamanhos() {
      return this.config.tamanhos.slice();
    }

    cores() {
      return CORES.map((cor) => Object.assign({}, cor));
    }

    resumo() {
      return Object.assign({}, RESUMO);
    }

    resumoEstoque() {
      return Object.assign({}, RESUMO_ESTOQUE);
    }

    alertas() {
      return ALERTAS;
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

    filtrar(lista, filtro) {
      const termo = this.normalizar(((filtro && filtro.termo) || '').trim());
      const situacao = (filtro && filtro.situacao) || '';
      return lista.filter((item) => {
        return (!termo || this.normalizar(item.name).includes(termo)) &&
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

    adicionarTamanho(lista, nome) {
      const valor = String(nome || '').trim().toUpperCase();
      const existe = lista.some((tamanho) => tamanho.toLowerCase() === valor.toLowerCase());
      if (!valor || existe) {
        return lista;
      }
      return [...lista, valor];
    }

    adicionarCor(lista, nome, hex) {
      const valor = String(nome || '').trim();
      const existe = lista.some((cor) => cor.name.toLowerCase() === valor.toLowerCase());
      if (!valor || existe) {
        return lista;
      }
      return [...lista, { name: valor, hex: hex }];
    }

    removerItem(lista, indice) {
      return lista.filter((item, i) => i !== indice);
    }

  }

  angular
    .module('luci.core')
    .service('AdminService', AdminService);
})();
