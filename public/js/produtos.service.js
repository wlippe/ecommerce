(() => {
  'use strict';

  const PRODUTOS = [
    {
      id: 1,
      name: 'Camiseta Essential',
      price: 59.90,
      promoPrice: null,
      colors: [
        { name: 'Preto', hex: '#222222', stock: { PP: 2, P: 5, M: 8, G: 4, GG: 1 } },
        { name: 'Branco', hex: '#f5f5f0', stock: { PP: 0, P: 3, M: 5, G: 2, GG: 0 } },
        { name: 'Verde oliva', hex: '#737b5b', stock: { PP: 0, P: 0, M: 3, G: 2, GG: 0 } }
      ],
      images: [
        'https://images.unsplash.com/photo-1521572163474-6864f9cf17ab?auto=format&fit=crop&w=1000&q=85',
        'https://images.unsplash.com/photo-1503341504253-dff4815485f1?auto=format&fit=crop&w=1000&q=85'
      ]
    },
    {
      id: 2,
      name: 'Camiseta Urban',
      price: 79.90,
      promoPrice: 64.90,
      colors: [
        { name: 'Areia', hex: '#c9b99e', stock: { PP: 0, P: 2, M: 4, G: 3, GG: 1 } },
        { name: 'Preto', hex: '#222222', stock: { PP: 1, P: 3, M: 3, G: 0, GG: 0 } }
      ],
      images: [
        'https://images.unsplash.com/photo-1583743814966-8936f5b7be1a?auto=format&fit=crop&w=1000&q=85',
        'https://images.unsplash.com/photo-1521572163474-6864f9cf17ab?auto=format&fit=crop&w=1000&q=85'
      ]
    },
    {
      id: 3,
      name: 'Camiseta Boxy',
      price: 89.90,
      promoPrice: null,
      colors: [
        { name: 'Cinza', hex: '#a8aaa5', stock: { PP: 0, P: 1, M: 4, G: 4, GG: 2 } },
        { name: 'Off-white', hex: '#e8e4d9', stock: { PP: 0, P: 0, M: 2, G: 2, GG: 1 } }
      ],
      images: [
        'https://images.unsplash.com/photo-1503341504253-dff4815485f1?auto=format&fit=crop&w=1000&q=85',
        'https://images.unsplash.com/photo-1521572163474-6864f9cf17ab?auto=format&fit=crop&w=1000&q=85'
      ]
    },
    {
      id: 4,
      name: 'Camiseta Minimal',
      price: 49.90,
      promoPrice: 39.90,
      colors: [
        { name: 'Branco', hex: '#f5f5f0', stock: { PP: 2, P: 4, M: 5, G: 2, GG: 0 } },
        { name: 'Azul-marinho', hex: '#27374d', stock: { PP: 1, P: 2, M: 0, G: 2, GG: 1 } }
      ],
      images: [
        'https://images.unsplash.com/photo-1576566588028-4147f3842f27?auto=format&fit=crop&w=1000&q=85',
        'https://images.unsplash.com/photo-1521572163474-6864f9cf17ab?auto=format&fit=crop&w=1000&q=85'
      ]
    },
    {
      id: 5,
      name: 'Camiseta Relax',
      price: 69.90,
      promoPrice: null,
      colors: [
        { name: 'Terracota', hex: '#b96b4c', stock: { PP: 0, P: 2, M: 3, G: 2, GG: 1 } },
        { name: 'Preto', hex: '#222222', stock: { PP: 0, P: 1, M: 2, G: 0, GG: 0 } }
      ],
      images: [
        'https://images.unsplash.com/photo-1562157873-818bc0726f68?auto=format&fit=crop&w=1000&q=85',
        'https://images.unsplash.com/photo-1503341504253-dff4815485f1?auto=format&fit=crop&w=1000&q=85'
      ]
    },
    {
      id: 6,
      name: 'Camiseta Daily',
      price: 34.90,
      promoPrice: null,
      colors: [
        { name: 'Branco', hex: '#f5f5f0', stock: { PP: 3, P: 5, M: 5, G: 3, GG: 1 } },
        { name: 'Preto', hex: '#222222', stock: { PP: 2, P: 4, M: 4, G: 2, GG: 1 } }
      ],
      images: [
        'https://images.unsplash.com/photo-1586363104862-3a5e2ab60d99?auto=format&fit=crop&w=1000&q=85',
        'https://images.unsplash.com/photo-1521572163474-6864f9cf17ab?auto=format&fit=crop&w=1000&q=85'
      ]
    },
    {
      id: 7,
      name: 'Camiseta Classic',
      price: 99.90,
      promoPrice: 84.90,
      colors: [
        { name: 'Verde oliva', hex: '#737b5b', stock: { PP: 0, P: 1, M: 2, G: 2, GG: 1 } },
        { name: 'Areia', hex: '#c9b99e', stock: { PP: 0, P: 0, M: 1, G: 2, GG: 1 } }
      ],
      images: [
        'https://images.unsplash.com/photo-1551488831-00ddcb6c6bd3?auto=format&fit=crop&w=1000&q=85',
        'https://images.unsplash.com/photo-1521572163474-6864f9cf17ab?auto=format&fit=crop&w=1000&q=85'
      ]
    },
    {
      id: 8,
      name: 'Camiseta Oversized',
      price: 74.90,
      promoPrice: null,
      colors: [
        { name: 'Preto', hex: '#222222', stock: { PP: 0, P: 0, M: 2, G: 4, GG: 3 } },
        { name: 'Cinza', hex: '#a8aaa5', stock: { PP: 0, P: 1, M: 2, G: 2, GG: 1 } }
      ],
      images: [
        'https://images.unsplash.com/photo-1583743814966-8936f5b7be1a?auto=format&fit=crop&w=1000&q=85',
        'https://images.unsplash.com/photo-1562157873-818bc0726f68?auto=format&fit=crop&w=1000&q=85'
      ]
    },
    {
      id: 9,
      name: 'Camiseta Essential Manga Longa',
      price: 100,
      promoPrice: null,
      colors: [
        { name: 'Preto', hex: '#222222', stock: { PP: 0, P: 1, M: 2, G: 2, GG: 1 } }
      ],
      images: [
        'https://images.unsplash.com/photo-1618354691373-d851c5c3a990?auto=format&fit=crop&w=1000&q=85'
      ]
    },
    {
      id: 10,
      name: 'Camiseta Básica',
      price: 29.90,
      promoPrice: null,
      colors: [
        { name: 'Branco', hex: '#f5f5f0', stock: { PP: 2, P: 5, M: 6, G: 3, GG: 2 } },
        { name: 'Azul-marinho', hex: '#27374d', stock: { PP: 1, P: 2, M: 3, G: 2, GG: 1 } }
      ],
      images: [
        'https://images.unsplash.com/photo-1576566588028-4147f3842f27?auto=format&fit=crop&w=1000&q=85'
      ]
    }
  ];

  class ProdutosService {

    static get $inject() {
      return ['$q'];
    }

    constructor($q) {
      this.$q = $q;
    }

    listar() {
      return this.$q.resolve(PRODUTOS);
    }

    normalizar(texto) {
      return String(texto).toLocaleLowerCase('pt-BR');
    }

    ehPromocao(produto) {
      return !!(produto.promoPrice && produto.promoPrice > 0);
    }

    precoEfetivo(produto) {
      if (this.ehPromocao(produto)) {
        return produto.promoPrice;
      }
      return produto.price;
    }

    estoqueCor(cor) {
      return Object.keys(cor.stock).reduce((soma, tamanho) => soma + cor.stock[tamanho], 0);
    }

    estoqueTotal(produto) {
      return produto.colors.reduce((soma, cor) => soma + this.estoqueCor(cor), 0);
    }

    temTamanho(produto, tamanho) {
      return produto.colors.some((cor) => (cor.stock[tamanho] || 0) > 0);
    }

    coresDoCatalogo(lista) {
      const vistas = {};
      const resultado = [];
      lista.forEach((produto) => {
        produto.colors.forEach((cor) => {
          if (this.estoqueCor(cor) > 0 && !vistas[cor.name]) {
            vistas[cor.name] = true;
            resultado.push({ nome: cor.name, hex: cor.hex });
          }
        });
      });
      return resultado;
    }

    coresCorrespondentes(produto, filtros) {
      const cores = (filtros && filtros.cores) || [];
      const tamanho = (filtros && filtros.tamanho) || 'TODOS';
      return produto.colors.filter((cor) => {
        return this.estoqueCor(cor) > 0 &&
          (cores.length === 0 || cores.indexOf(cor.name) > -1) &&
          (tamanho === 'TODOS' || (cor.stock[tamanho] || 0) > 0);
      });
    }

    filtrar(lista, filtros) {
      const termo = this.normalizar((filtros.termo || '').trim());
      return lista.filter((produto) => {
        if (this.estoqueTotal(produto) <= 0) {
          return false;
        }
        const texto = this.normalizar([produto.name, ...produto.colors.map((cor) => cor.name)].join(' '));
        return (!termo || texto.includes(termo)) && this.coresCorrespondentes(produto, filtros).length > 0;
      });
    }

    sugestoes(lista, filtrados, maximo) {
      const ids = filtrados.map((produto) => produto.id);
      return lista
        .filter((produto) => this.estoqueTotal(produto) > 0 && ids.indexOf(produto.id) === -1)
        .slice(0, maximo);
    }

  }

  angular
    .module('luci.core')
    .service('ProdutosService', ProdutosService);
})();
