(() => {
  'use strict';

  // Tipos de chave PIX e de meio de pagamento (os mesmos de ModelConta e ModelRecebimento no servidor).
  const CHAVE_CPF = 1;
  const CHAVE_CNPJ = 2;
  const CHAVE_EMAIL = 3;
  const CHAVE_TELEFONE = 4;
  const CHAVE_ALEATORIA = 5;
  const TIPOS_CHAVE = {
    1: 'CPF',
    2: 'CNPJ',
    3: 'E-mail',
    4: 'Telefone',
    5: 'Chave aleatória'
  };
  const TIPO_PIX_MANUAL = 1;
  const TIPOS = {
    1: 'PIX (confirmação manual)'
  };

  // Pagamento: os meios disponíveis no checkout (público, só id, tipo e nome) e o cadastro do painel de contas bancárias
  // e meios de pagamento. Também formata documento e chave PIX para exibir.
  class PagamentoService {

    static get $inject() {
      return ['ApiService'];
    }

    constructor(ApiService) {
      this.api = ApiService;
      this.CHAVE_CPF = CHAVE_CPF;
      this.CHAVE_CNPJ = CHAVE_CNPJ;
      this.CHAVE_EMAIL = CHAVE_EMAIL;
      this.CHAVE_TELEFONE = CHAVE_TELEFONE;
      this.CHAVE_ALEATORIA = CHAVE_ALEATORIA;
      this.TIPO_PIX_MANUAL = TIPO_PIX_MANUAL;
      this.tiposChave = Object.keys(TIPOS_CHAVE).map((tipo) => ({ tipo: Number(tipo), rotulo: TIPOS_CHAVE[tipo] }));
      this.tipos = Object.keys(TIPOS).map((tipo) => ({ tipo: Number(tipo), rotulo: TIPOS[tipo] }));
    }

    disponiveis() {
      return this.api.get('/api/recebimentos').then((lista) => lista || []);
    }

    listarRecebimentos() {
      return this.api.get('/api/recebimentos/todos').then((lista) => lista || []);
    }

    salvarRecebimento(recebimento) {
      const dados = {
        tipo: recebimento.tipo,
        nome: recebimento.nome,
        instrucoes: recebimento.instrucoes || null,
        ordem: recebimento.ordem,
        ativo: recebimento.ativo ? 1 : 0,
        id_conta: recebimento.idConta || null
      };
      if (recebimento.id) {
        dados.id = recebimento.id;
      }
      return this.api.post('/api/recebimentos/salvar', dados);
    }

    removerRecebimento(recebimento) {
      return this.api.post('/api/recebimentos/remover', { id: recebimento.id });
    }

    listarContas() {
      return this.api.get('/api/contas').then((lista) => lista || []);
    }

    salvarConta(conta) {
      const dados = {
        titular: conta.titular,
        documento: conta.documento,
        banco: conta.banco,
        agencia: conta.agencia || null,
        numero: conta.numero || null,
        tipo_chave: conta.tipoChave,
        chave: conta.chave,
        ativo: conta.ativo ? 1 : 0
      };
      if (conta.id) {
        dados.id = conta.id;
      }
      return this.api.post('/api/contas/salvar', dados);
    }

    removerConta(conta) {
      return this.api.post('/api/contas/remover', { id: conta.id });
    }

    rotuloTipoChave(tipo) {
      return TIPOS_CHAVE[tipo] || '—';
    }

    rotuloTipo(tipo) {
      return TIPOS[tipo] || '—';
    }

    // CPF "529.982.247-25" ou CNPJ "11.222.333/0001-81" a partir dos dígitos.
    formatarDocumento(documento) {
      const numeros = String(documento || '');
      if (numeros.length === 11) {
        return numeros.replace(/^(\d{3})(\d{3})(\d{3})(\d{2})$/, '$1.$2.$3-$4');
      }
      if (numeros.length === 14) {
        return numeros.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5');
      }
      return numeros;
    }

    // Chave PIX para ler na tela (a cópia usa o valor gravado, que é o que o banco aceita).
    formatarChave(tipo, chave) {
      if (tipo === CHAVE_CPF || tipo === CHAVE_CNPJ) {
        return this.formatarDocumento(chave);
      }
      if (tipo === CHAVE_TELEFONE) {
        return String(chave || '').replace(/^\+55(\d{2})(\d{4,5})(\d{4})$/, '+55 ($1) $2-$3');
      }
      return chave || '';
    }

  }

  angular
    .module('luci.core')
    .service('PagamentoService', PagamentoService);
})();
