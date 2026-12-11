(() => {
  'use strict';

  // <app-modal-secao aberto secao="seção ou null (nova)" produtos="lista do painel" salvando on-fechar on-salvar="fn(secao)">: cadastra ou edita uma
  // seção da home. No tipo manual escolhe os produtos e a ordem. Emite {id, titulo, tipo, limite, ativo, produtos: [ids em ordem]}; quem abriu
  // grava e fecha.
  const LIMITE_TITULO = 60;
  const TIPO_MANUAL = 4;
  const TIPOS = [
    { valor: 1, rotulo: 'Novidades', descricao: 'Os produtos publicados mais recentes.' },
    { valor: 2, rotulo: 'Ofertas', descricao: 'Produtos em promoção, do maior desconto para o menor.' },
    { valor: 3, rotulo: 'Mais vendidos', descricao: 'Os mais vendidos nos últimos 90 dias (pedidos pagos ou concluídos).' },
    { valor: TIPO_MANUAL, rotulo: 'Escolha manual', descricao: '' }
  ];

  angular
    .module('luci.modal-secao', ['luci.core', 'luci.modal', 'luci.filtro-tabela'])
    .component('appModalSecao', {
      templateUrl: '/public/components/modal-secao/modal-secao.html',
      bindings: {
        aberto: '<',
        secao: '<',
        produtos: '<',
        salvando: '<',
        onFechar: '&',
        onSalvar: '&'
      },
      controller: 'ModalSecaoController'
    });

  class ModalSecaoController {

    // Começa com uma seção em branco e sem produtos escolhidos.
    constructor() {
      this.limiteTitulo = LIMITE_TITULO;
      this.tipos = TIPOS;
      this.form = { titulo: '', tipo: 1, limite: 8, ativo: true };
      this.escolhidos = [];
      this.opcoes = [];
      this.filtro = { termo: '' };
    }

    // Cada abertura recomeça com uma cópia da seção (ou em branco: novidades, limite 8, ativa).
    $onChanges(mudancas) {
      if (mudancas.aberto && this.aberto) {
        const s = this.secao || {};
        this.form = {
          titulo: s.titulo || '',
          tipo: s.tipo || 1,
          limite: s.limite || 8,
          ativo: this.secao ? s.ativo === true : true
        };
        const lista = this.produtos || [];
        this.escolhidos = (s.idsProdutos || [])
          .map((id) => lista.find((p) => p.id === id))
          .filter((p) => !!p);
        this.filtro = { termo: '' };
        this.atualizarOpcoes();
      }
    }

    // Texto de ajuda do tipo de seção escolhido.
    descricaoTipo() {
      const tipo = TIPOS.find((t) => t.valor === this.form.tipo);
      return tipo ? tipo.descricao : '';
    }

    // Guarda a busca digitada e refaz a lista de produtos disponíveis.
    filtrar(filtro) {
      this.filtro = filtro;
      this.atualizarOpcoes();
    }

    // Produtos do painel que ainda não estão na seção e combinam com a busca (nome ou SKU).
    atualizarOpcoes() {
      const termo = (this.filtro.termo || '').trim().toLocaleLowerCase('pt-BR');
      const usados = this.escolhidos.map((p) => p.id);
      this.opcoes = (this.produtos || []).filter((p) => {
        if (usados.indexOf(p.id) > -1) {
          return false;
        }
        return !termo || (p.nome + ' ' + (p.sku || '')).toLocaleLowerCase('pt-BR').indexOf(termo) > -1;
      });
    }

    // Inclui o produto no fim da lista escolhida.
    adicionar(produto) {
      this.escolhidos = [...this.escolhidos, produto];
      this.atualizarOpcoes();
    }

    // Tira da lista escolhida o produto da posição indicada.
    retirar(indice) {
      this.escolhidos = this.escolhidos.filter((p, i) => i !== indice);
      this.atualizarOpcoes();
    }

    // direcao: -1 sobe, 1 desce (a lista é substituída por uma nova).
    mover(indice, direcao) {
      const alvo = indice + direcao;
      if (alvo < 0 || alvo >= this.escolhidos.length) {
        return;
      }
      const lista = this.escolhidos.slice();
      lista[indice] = this.escolhidos[alvo];
      lista[alvo] = this.escolhidos[indice];
      this.escolhidos = lista;
    }

    // Limite de produtos da seção, como número.
    limite() {
      return parseInt(this.form.limite, 10);
    }

    // Título preenchido, limite de 1 a 20 e, no tipo manual, ao menos um produto.
    isValido() {
      const limite = this.limite();
      if (!(this.form.titulo || '').trim() || !(limite >= 1 && limite <= 20)) {
        return false;
      }
      return this.form.tipo !== TIPO_MANUAL || this.escolhidos.length > 0;
    }

    // Emite a seção digitada, com os ids dos produtos em ordem.
    salvar() {
      if (this.salvando || !this.isValido()) {
        return;
      }
      this.onSalvar({
        secao: {
          id: this.secao ? this.secao.id : null,
          titulo: this.form.titulo.trim(),
          tipo: this.form.tipo,
          limite: this.limite(),
          ativo: this.form.ativo === true,
          produtos: this.escolhidos.map((p) => p.id)
        }
      });
    }

  }

  angular
    .module('luci.modal-secao')
    .controller('ModalSecaoController', ModalSecaoController);
})();
