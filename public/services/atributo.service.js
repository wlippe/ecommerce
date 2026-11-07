(() => {
  'use strict';

  // Opções do produto. tipo: 'tamanhos', 'cores' ou 'modelagens' (mesmo nome da rota).
  class AtributoService {

    static get $inject() {
      return ['ApiService'];
    }

    constructor(ApiService) {
      this.api = ApiService;
    }

    listar(tipo) {
      return this.api.get('/api/' + tipo).then((lista) => lista || []);
    }

    salvar(tipo, item) {
      const dados = { nome: item.nome };
      if (item.id) {
        dados.id = item.id;
      }
      if (item.hex) {
        dados.hex = item.hex;
      }
      return this.api.post('/api/' + tipo + '/salvar', dados);
    }

    remover(tipo, item) {
      return this.api.post('/api/' + tipo + '/remover', { id: item.id });
    }

  }

  angular
    .module('luci.core')
    .service('AtributoService', AtributoService);
})();
