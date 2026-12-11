(() => {
  'use strict';

  // Opções do produto. tipo: 'tamanhos', 'cores', 'modelagens' ou 'categorias' (mesmo nome da rota).
  class AtributoService {

    // Dependências injetadas pelo AngularJS.
    static get $inject() {
      return ['ApiService'];
    }

    // Guarda o ApiService.
    constructor(ApiService) {
      this.api = ApiService;
    }

    // O painel lê as categorias inativas também (a rota pública só devolve as ativas).
    listar(tipo) {
      let rota = '/api/' + tipo;
      if (tipo === 'categorias') {
        rota = '/api/categorias/todas';
      }
      return this.api.get(rota).then((lista) => lista || []);
    }

    // Cadastra (sem id) ou altera a opção; só envia os campos que o tipo usa.
    salvar(tipo, item) {
      const dados = { nome: item.nome };
      if (item.id) {
        dados.id = item.id;
      }
      if (tipo === 'modelagens') {
        dados.guia = item.guia || '';
      }
      if (item.hex) {
        dados.hex = item.hex;
      }
      if (item.ordem !== undefined && item.ordem !== null) {
        dados.ordem = item.ordem;
      }
      if (item.ativo !== undefined) {
        dados.ativo = item.ativo ? 1 : 0;
      }
      return this.api.post('/api/' + tipo + '/salvar', dados);
    }

    // Exclui a opção pelo id (409 se estiver em uso).
    remover(tipo, item) {
      return this.api.post('/api/' + tipo + '/remover', { id: item.id });
    }

  }

  angular
    .module('luci.core')
    .service('AtributoService', AtributoService);
})();
