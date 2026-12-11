(() => {
  'use strict';

  // Tipos de transportadora (os mesmos de ModelTransportadora no servidor).
  const TIPOS = {
    1: 'Melhor Envio',
    2: 'Manual (em breve)',
    3: 'Retirada na loja'
  };

  const UFS = ['AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI',
    'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'];

  // Frete: cotação do carrinho por CEP (o servidor lê os itens do cookie), busca do endereço pelo CEP e o cadastro de
  // transportadoras do painel.
  // Os valores da cotação são só para exibição; o pedido cota de novo no servidor.
  class FreteService {

    // Dependências injetadas pelo AngularJS.
    static get $inject() {
      return ['ApiService'];
    }

    // Guarda o ApiService.
    constructor(ApiService) {
      this.api = ApiService;
      this.tipos = TIPOS;
      this.ufs = UFS;
    }

    // Devolve {opcoes: ModelCotacao[], aviso}; aviso vem quando o Melhor Envio falhou e só sobrou a retirada.
    cotar(cep) {
      return this.api.postCompleto('/api/frete/cotar', { cep: cep }).then((resposta) => ({
        opcoes: resposta.data || [],
        aviso: typeof resposta.meta === 'string' ? resposta.meta : null
      }));
    }

    // Cota UMA unidade da variação (página do produto), sem tocar no carrinho; mesmo retorno do cotar.
    cotarProduto(idVariacao, cep) {
      return this.api.postCompleto('/api/frete/cotar-produto', { id_variacao: idVariacao, cep: cep }).then((resposta) => ({
        opcoes: resposta.data || [],
        aviso: typeof resposta.meta === 'string' ? resposta.meta : null
      }));
    }

    // Endereço do CEP pelo ViaCEP ({cep, logradouro, bairro, cidade, uf}); 422 CEP inválido ou desconhecido, 503 serviço fora.
    buscarCep(cep) {
      return this.api.get('/api/cep?cep=' + encodeURIComponent(cep));
    }

    // Transportadoras do painel.
    listarTransportadoras() {
      return this.api.get('/api/transportadoras').then((lista) => lista || []);
    }

    // Cadastra (sem id) ou altera a transportadora.
    salvarTransportadora(transportadora) {
      const dados = {
        nome: transportadora.nome,
        tipo: transportadora.tipo,
        ativo: transportadora.ativo ? 1 : 0,
        prazo_extra: transportadora.prazoExtra,
        cep: transportadora.cep || null,
        servicos: transportadora.servicos || null,
        descricao: transportadora.descricao || null
      };
      if (transportadora.id) {
        dados.id = transportadora.id;
      }
      return this.api.post('/api/transportadoras/salvar', dados);
    }

    // Exclui a transportadora.
    removerTransportadora(transportadora) {
      return this.api.post('/api/transportadoras/remover', { id: transportadora.id });
    }

    // Situação do token do Melhor Envio ({configurado, sandbox, venceEm, diasParaVencer, aviso}); nunca traz o token (E28).
    situacaoMelhorEnvio() {
      return this.api.get('/api/transportadoras/melhor-envio');
    }

    // Teste de conexão: {resultado: ok | recusado | indisponivel, mensagem}.
    testarMelhorEnvio() {
      return this.api.post('/api/transportadoras/melhor-envio/testar', {});
    }

    // Nome do tipo de transportadora.
    rotuloTipo(tipo) {
      return TIPOS[tipo] || '—';
    }

    // "até 1 dia útil" / "até 5 dias úteis"
    rotuloPrazo(prazo) {
      if (prazo <= 0) {
        return 'no mesmo dia útil';
      }
      return 'até ' + prazo + (prazo === 1 ? ' dia útil' : ' dias úteis');
    }

    // "01001000" vira "01001-000".
    formatarCep(cep) {
      const numeros = String(cep || '');
      return numeros.length === 8 ? numeros.slice(0, 5) + '-' + numeros.slice(5) : numeros;
    }

    // Soma valores em reais em centavos inteiros (sem erro de casas decimais).
    somar(valores) {
      const centavos = valores.reduce((soma, valor) => soma + Math.round((valor || 0) * 100), 0);
      return centavos / 100;
    }

  }

  angular
    .module('luci.core')
    .service('FreteService', FreteService);
})();
