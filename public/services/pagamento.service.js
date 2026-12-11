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
  const TIPO_PIX_AUTOMATICO = 2;
  const TIPO_CARTAO = 3;
  const TIPOS = {
    1: 'PIX (confirmação manual)',
    2: 'PIX automático (Mercado Pago)',
    3: 'Cartão (Mercado Pago)'
  };
  // Cartão (E25): Card Payment Brick do SDK do Mercado Pago, que só a view do checkout carrega (com a Public Key na meta
  // "mercado-pago"). O número do cartão fica nos campos do Brick; a loja recebe só o token de uso único.
  const META_MERCADO_PAGO = 'meta[name="mercado-pago"]';
  const PARCELAS_MAXIMAS = 12;

  // Situações da cobrança do PIX automático (as mesmas de ModelPagamento) e a cor do <app-status> de cada uma.
  const SITUACOES_HISTORICO = {
    1: { tipo: 'low', texto: 'Gerando o PIX' },
    2: { tipo: 'low', texto: 'Aguardando o pagamento' },
    3: { tipo: 'ok', texto: 'Pagamento aprovado' },
    4: { tipo: 'out', texto: 'Cancelado' },
    5: { tipo: 'out', texto: 'Expirado' },
    6: { tipo: 'out', texto: 'Não foi possível gerar o PIX' }
  };

  // Limites da expiração em minutos por tipo (os mesmos de ModelRecebimento) e do desconto (%).
  const EXPIRACAO = {
    1: { padrao: 120, minimo: 30, maximo: 4320 },
    2: { padrao: 30, minimo: 30, maximo: 1440 },
    3: { padrao: 60, minimo: 30, maximo: 1440 }
  };
  const DESCONTO_MAXIMO = 50;

  // Pagamento: os meios disponíveis no checkout (público, só id, tipo e nome) e o cadastro do painel de contas bancárias
  // e meios de pagamento. Também formata documento e chave PIX para exibir.
  class PagamentoService {

    // Dependências injetadas pelo AngularJS.
    static get $inject() {
      return ['$q', '$window', 'ApiService'];
    }

    // Guarda o $q, o $window e o ApiService.
    constructor($q, $window, ApiService) {
      this.$q = $q;
      this.$window = $window;
      this.api = ApiService;
      this.TIPO_CARTAO = TIPO_CARTAO;
      this.CHAVE_CPF = CHAVE_CPF;
      this.CHAVE_CNPJ = CHAVE_CNPJ;
      this.CHAVE_EMAIL = CHAVE_EMAIL;
      this.CHAVE_TELEFONE = CHAVE_TELEFONE;
      this.CHAVE_ALEATORIA = CHAVE_ALEATORIA;
      this.TIPO_PIX_MANUAL = TIPO_PIX_MANUAL;
      this.TIPO_PIX_AUTOMATICO = TIPO_PIX_AUTOMATICO;
      this.tiposChave = Object.keys(TIPOS_CHAVE).map((tipo) => ({ tipo: Number(tipo), rotulo: TIPOS_CHAVE[tipo] }));
      this.DESCONTO_MAXIMO = DESCONTO_MAXIMO;
      this.filtrosHistorico = [{ valor: '', rotulo: 'Todas as situações' }].concat(
        Object.keys(SITUACOES_HISTORICO).map((s) => ({ valor: s, rotulo: SITUACOES_HISTORICO[s].texto })));
      this.tipos = Object.keys(TIPOS).map((tipo) => ({ tipo: Number(tipo), rotulo: TIPOS[tipo] }));
    }

    // Meios de pagamento que o checkout pode oferecer.
    disponiveis() {
      return this.api.get('/api/recebimentos').then((lista) => lista || []);
    }

    // Limites {padrao, minimo, maximo} de minutos da expiração do tipo.
    limitesExpiracao(tipo) {
      return EXPIRACAO[tipo] || EXPIRACAO[TIPO_PIX_MANUAL];
    }

    // Painel (E24): histórico de transações paginado no servidor: {itens, meta}. params: situacao, pagina, por_pagina, busca, ordem, direcao.
    listarHistorico(params) {
      return this.api.getPagina('/api/pagamentos', params);
    }

    // Rótulo e classe da situação da cobrança no histórico.
    situacaoHistorico(situacao) {
      return SITUACOES_HISTORICO[situacao] || SITUACOES_HISTORICO[1];
    }

    // Formata AAAA-MM-DD hh:mm como dd/mm/aaaa hh:mm.
    formatarData(texto) {
      const partes = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(String(texto || ''));
      if (!partes) {
        return '';
      }
      return partes[3] + '/' + partes[2] + '/' + partes[1] + ' ' + partes[4] + ':' + partes[5];
    }

    // Ajuda do meio no checkout: o que acontece depois de finalizar, o prazo e o desconto.
    ajudaMeio(meio) {
      let texto = 'Os dados para o PIX aparecem depois de finalizar. A loja confirma o pagamento.';
      if (meio.tipo === TIPO_PIX_AUTOMATICO) {
        texto = 'O QR Code e o código copia e cola aparecem depois de finalizar.';
      }
      if (meio.tipo === TIPO_CARTAO) {
        texto = 'Crédito' + (meio.parcelas > 1 ? ' em até ' + meio.parcelas + 'x' : '') + ' ou débito, aqui mesmo no site, na revisão.';
        if (meio.desconto > 0) {
          texto += ' ' + String(meio.desconto).replace('.', ',') + '% de desconto.';
        }
        return texto;
      }
      texto += ' Pague em até ' + this.rotuloExpiracao(meio.expiracao || EXPIRACAO[meio.tipo].padrao) + '.';
      if (meio.desconto > 0) {
        texto += ' ' + String(meio.desconto).replace('.', ',') + '% de desconto.';
      }
      return texto;
    }

    // "Pague em até 2 horas": minutos em texto curto para a ajuda do checkout.
    rotuloExpiracao(minutos) {
      if (minutos % 1440 === 0) {
        return minutos / 1440 === 1 ? '1 dia' : (minutos / 1440) + ' dias';
      }
      if (minutos >= 60 && minutos % 60 === 0) {
        return minutos / 60 === 1 ? '1 hora' : (minutos / 60) + ' horas';
      }
      return minutos + ' minutos';
    }

    // Cartão: parcelas que o total aceita, o mesmo limite do servidor (ModelRecebimento::getParcelasPermitidas): o máximo do
    // meio, sem parcela abaixo do valor mínimo; pelo menos 1.
    parcelasPermitidas(total, meio) {
      const maximo = Math.min(Math.max((meio && meio.parcelas) || 1, 1), PARCELAS_MAXIMAS);
      const minima = Math.round(((meio && meio.parcelaMinima) || 0) * 100);
      const centavos = Math.round((total || 0) * 100);
      let parcelas = maximo;
      if (minima > 0) {
        parcelas = Math.min(parcelas, Math.floor(centavos / minima));
      }
      return Math.max(parcelas, 1);
    }

    // Diz se o meio é o cartão.
    isCartao(meio) {
      return !!meio && meio.tipo === TIPO_CARTAO;
    }

    // A view carregou o SDK e escreveu a Public Key: o Brick pode ser montado.
    isCartaoDisponivel() {
      const meta = this.$window.document.querySelector(META_MERCADO_PAGO);
      return !!(meta && meta.dataset.chavePublica && typeof this.$window.MercadoPago === 'function');
    }

    // Monta o Card Payment Brick no elemento de id "elemento": opcoes {valor (reais), parcelas (máximo), email, aoEnviar(dados)
    // (devolve uma promessa; resolvida, o Brick encerra o "processando"), aoErro(erro)}. Devolve a promessa do controlador do
    // Brick (unmount). aoEnviar recebe só o que a loja envia ao servidor (dadosCartao); nada do cartão fica guardado.
    montarCartao(elemento, opcoes) {
      if (!this.isCartaoDisponivel()) {
        return this.$q.reject();
      }
      const chave = this.$window.document.querySelector(META_MERCADO_PAGO).dataset.chavePublica;
      const mp = new this.$window.MercadoPago(chave, { locale: 'pt-BR' });
      const configuracao = {
        initialization: { amount: opcoes.valor, payer: { email: opcoes.email || '' } },
        customization: {
          paymentMethods: { minInstallments: 1, maxInstallments: opcoes.parcelas, types: { excluded: ['prepaid_card'] } },
          visual: { style: { theme: 'default' } }
        },
        callbacks: {
          onReady: angular.noop,
          // Envio do Brick: repassa o formulário ao aoEnviar e devolve a promessa nativa que o SDK espera.
          onSubmit: (formulario, adicionais) => new this.$window.Promise((resolver, rejeitar) => {
            this.$q.when(opcoes.aoEnviar(this.dadosCartao(formulario, adicionais))).then(resolver, rejeitar);
          }),
          onError: (erro) => opcoes.aoErro(erro)
        }
      };
      return this.$q.when(mp.bricks().create('cardPayment', elemento, configuracao));
    }

    // Desmonta o Brick do cartão, se estiver montado.
    desmontarCartao(controlador) {
      if (controlador && typeof controlador.unmount === 'function') {
        try {
          controlador.unmount();
        } catch (erro) {
          // O Brick já saiu da tela.
        }
      }
    }

    // Campos do servidor a partir do onSubmit do Brick: token de uso único, bandeira, tipo (crédito/débito), parcelas, os
    // 4 últimos dígitos, o valor que o Brick mostrou e o documento do pagador (só repassado ao Mercado Pago).
    dadosCartao(formulario, adicionais) {
      const dados = formulario || {};
      const extra = adicionais || {};
      const pagador = dados.payer || {};
      const documento = pagador.identification || {};
      return {
        cartao_token: dados.token || null,
        cartao_bandeira: dados.payment_method_id || null,
        cartao_tipo: dados.payment_type_id || extra.paymentTypeId || 'credit_card',
        cartao_parcelas: dados.installments || 1,
        cartao_final: extra.lastFourDigits || null,
        cartao_valor: dados.transaction_amount || null,
        cartao_documento_tipo: documento.type || null,
        cartao_documento: documento.number || null
      };
    }

    // Painel: {itens, mercadoPago: {configurado, sandbox}} (o meta da lista; nunca traz credencial).
    listarRecebimentos() {
      return this.api.getCompleto('/api/recebimentos/todos').then((corpo) => ({
        itens: corpo.data || [],
        mercadoPago: corpo.meta || { configurado: false, sandbox: true, webhook: false, cartao: false }
      }));
    }

    // Cadastra (sem id) ou altera o meio de pagamento.
    salvarRecebimento(recebimento) {
      const dados = {
        tipo: recebimento.tipo,
        nome: recebimento.nome,
        instrucoes: recebimento.instrucoes || null,
        ordem: recebimento.ordem,
        ativo: recebimento.ativo ? 1 : 0,
        id_conta: recebimento.tipo === TIPO_PIX_MANUAL ? (recebimento.idConta || null) : null,
        expiracao: recebimento.expiracao,
        desconto: recebimento.desconto || 0,
        parcelas: recebimento.parcelas || 1,
        parcela_minima: recebimento.parcelaMinima || 0
      };
      if (recebimento.id) {
        dados.id = recebimento.id;
      }
      return this.api.post('/api/recebimentos/salvar', dados);
    }

    // Exclui o meio de pagamento.
    removerRecebimento(recebimento) {
      return this.api.post('/api/recebimentos/remover', { id: recebimento.id });
    }

    // Contas bancárias da loja.
    listarContas() {
      return this.api.get('/api/contas').then((lista) => lista || []);
    }

    // Cadastra (sem id) ou altera a conta bancária.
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

    // Exclui a conta bancária (409 se em uso).
    removerConta(conta) {
      return this.api.post('/api/contas/remover', { id: conta.id });
    }

    // Nome do tipo de meio de pagamento.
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
