(() => {
  'use strict';

  // Situações do pedido, do pagamento e do envio (as mesmas de ModelPedido no servidor) e a cor do <app-status> de cada uma.
  const SITUACOES = {
    1: 'low',
    2: 'ok',
    3: 'out',
    4: 'out',
    5: 'orange',
    6: 'ok'
  };
  const PAGAMENTOS = {
    1: 'low',
    2: 'ok',
    3: 'orange',
    4: 'arquivado'
  };
  const ENVIOS = {
    1: 'low',
    2: 'low',
    3: 'ok',
    4: 'ok',
    5: 'out'
  };
  // Situação da devolução por arrependimento (ModelDevolucao::SITUACAO_*): solicitada, recebida, concluída e recusada.
  const DEVOLUCOES = {
    1: 'low',
    2: 'orange',
    3: 'ok',
    4: 'out'
  };
  const ENVIO_POSTADO = 3;
  const SITUACAO_AGUARDANDO = 1;

  // Ações do painel (ModelPedido::ACAO_*; a lista permitida vem do servidor em pedido.acoes): botão do modal e confirmação.
  // perigo usa o botão vermelho; formulario diz que a ação tem campos próprios no modal (rastreio, nota, avaliação, justificativa);
  // devolucao leva o botão para a seção "Devolução" do modal (arrependimento).
  const ACOES = {
    confirmar: {
      rotulo: 'Confirmar pagamento', icone: 'bi-cash-coin', sucesso: 'Pagamento confirmado.',
      mensagem: 'Confirmar o pagamento do pedido nº {id}?',
      detalhe: 'O estoque dos itens é baixado e o cliente recebe o e-mail. Pago depois do prazo e sem estoque livre, o pedido fica em revisão.'
    },
    liberar: {
      rotulo: 'Liberar revisão', icone: 'bi-unlock', sucesso: 'Revisão liberada.',
      mensagem: 'Liberar a revisão do pedido nº {id}?',
      detalhe: 'O estoque é conferido de novo: havendo estoque livre, ele é baixado e o pedido fica pago.'
    },
    separar: {
      rotulo: 'Iniciar separação', icone: 'bi-box-seam', sucesso: 'Separação iniciada.',
      mensagem: 'Iniciar a separação do pedido nº {id}?',
      detalhe: 'O envio passa para "Separando".'
    },
    postar: {
      rotulo: 'Registrar postagem', rotuloRetirada: 'Pronto para retirada', icone: 'bi-truck', sucesso: 'Postagem registrada.',
      mensagem: 'Registrar a postagem do pedido nº {id}?', mensagemRetirada: 'Avisar que o pedido nº {id} está pronto para retirada?',
      detalhe: 'O cliente recebe o e-mail de envio.', formulario: true
    },
    entregar: {
      rotulo: 'Marcar entregue', rotuloRetirada: 'Marcar retirado', icone: 'bi-check2-circle', sucesso: 'Entrega registrada.',
      mensagem: 'Marcar o pedido nº {id} como entregue?', mensagemRetirada: 'Marcar o pedido nº {id} como retirado?',
      detalhe: 'O pedido fica concluído.'
    },
    nota: {
      rotulo: 'Salvar', titulo: 'Nota fiscal', icone: 'bi-check-lg', sucesso: 'Nota fiscal registrada.',
      mensagem: 'Registrar a nota fiscal nº {numero} no pedido nº {id}?',
      detalhe: 'A situação do pedido não muda; o registro fica na linha do tempo.', formulario: true
    },
    cancelar: {
      rotulo: 'Cancelar pedido', icone: 'bi-x-circle', sucesso: 'Pedido cancelado.', perigo: true,
      mensagem: 'Cancelar o pedido nº {id}?',
      detalhe: 'O cliente recebe o e-mail de cancelamento. Esta ação não pode ser desfeita.'
    },
    devolucao: {
      rotulo: 'Registrar devolução', icone: 'bi-arrow-return-left', sucesso: 'Devolução registrada.', perigo: true,
      mensagem: 'Registrar a devolução do pedido nº {id}?',
      detalhe: 'O estorno fica pendente. O estoque só volta depois da avaliação dos itens devolvidos.'
    },
    estornar: {
      rotulo: 'Marcar estorno feito', icone: 'bi-cash-stack', sucesso: 'Estorno registrado.',
      mensagem: 'O valor do pedido nº {id} já foi devolvido ao cliente?',
      detalhe: 'Faça o estorno no banco antes: aqui só fica registrado que ele foi feito.'
    },
    'receber-devolucao': {
      rotulo: 'Registrar recebimento', icone: 'bi-box-arrow-in-down', sucesso: 'Recebimento registrado.', devolucao: true,
      mensagem: 'Registrar que o produto devolvido do pedido nº {id} chegou à loja?',
      detalhe: 'Se o envio ainda não estava em devolução, ele passa para Devolução e o estorno fica pendente. O estoque só volta na avaliação dos itens.'
    },
    'avaliar-devolucao': {
      rotulo: 'Avaliar itens', icone: 'bi-clipboard-check', sucesso: 'Avaliação registrada.', devolucao: true, formulario: true,
      mensagem: 'Registrar a avaliação dos itens devolvidos do pedido nº {id}?',
      detalhe: 'As unidades informadas voltam ao estoque e o resto é registrado como avaria. Esta ação não pode ser desfeita.'
    },
    'recusar-devolucao': {
      rotulo: 'Recusar devolução', icone: 'bi-x-circle', sucesso: 'Devolução recusada.', perigo: true, devolucao: true, formulario: true,
      mensagem: 'Recusar a devolução do pedido nº {id}?',
      detalhe: 'O cliente recebe a justificativa por e-mail.'
    }
  };

  // Começo do detalhe da confirmação de cancelar, pela situação do pedido.
  const DETALHE_CANCELAR = {
    1: 'A reserva dos itens é liberada; o estoque físico não muda.',
    2: 'Os itens voltam ao estoque e o estorno fica pendente: faça o estorno e marque como feito.',
    5: 'Não houve baixa de estoque; o estorno fica pendente: faça o estorno e marque como feito.'
  };
  const BYTES_UUID = 16;

  // Pedidos do cliente logado: criar (checkout), listar e detalhar (só os próprios), a chave de idempotência da tentativa,
  // datas para exibir e a cópia da chave PIX. Também a lista e o detalhe do painel (todos os pedidos, só administrador).
  class PedidoService {

    static get $inject() {
      return ['$q', '$window', 'ApiService'];
    }

    constructor($q, $window, ApiService) {
      this.$q = $q;
      this.$window = $window;
      this.api = ApiService;
      this.SITUACAO_AGUARDANDO = SITUACAO_AGUARDANDO;
    }

    // Cliente: direito de arrependimento (desistir da compra). Devolve o pedido com a devolução (recibo, protocolo).
    arrepender(id, motivo) {
      return this.api.post('/api/pedidos/arrependimento', { id: id, motivo: motivo || null });
    }

    classeDevolucao(situacao) {
      return DEVOLUCOES[situacao] || 'out';
    }

    // Texto dos próximos passos da devolução, para o cliente, pela situação dela e pelo envio do pedido.
    proximosPassosDevolucao(pedido) {
      const devolucao = pedido && pedido.devolucao;
      if (!devolucao) {
        return '';
      }
      if (devolucao.situacao === 1) {
        if (pedido.envioSituacao >= ENVIO_POSTADO) {
          return 'Devolva o produto à loja (fale com a loja pelos contatos do rodapé para combinar a devolução). Depois de receber e conferir os itens, a loja devolve o valor pago pelo mesmo meio de pagamento.';
        }
        return 'Como o pedido ainda não foi enviado, a loja vai cancelá-lo e devolver o valor pago pelo mesmo meio de pagamento.';
      }
      if (devolucao.situacao === 2) {
        return 'A loja recebeu o produto devolvido e está conferindo os itens. Depois da conferência, o valor pago é devolvido pelo mesmo meio de pagamento.';
      }
      if (devolucao.situacao === 3) {
        return 'Devolução concluída. O valor pago é devolvido pela loja pelo mesmo meio de pagamento.';
      }
      return 'A loja não pôde aceitar a devolução. Em caso de dúvida, fale com a loja citando o protocolo.';
    }

    // dados: {chave, nome, email, telefone, cpf, recebimento, frete, cep, logradouro, numero, complemento, bairro, cidade, uf}.
    criar(dados) {
      return this.api.post('/api/pedidos/criar', dados);
    }

    listar() {
      return this.api.get('/api/pedidos').then((pedidos) => pedidos || []);
    }

    detalhe(id) {
      return this.api.get('/api/pedidos/detalhe?id=' + encodeURIComponent(id));
    }

    // Painel. params: {situacao (1 a 4), de, ate (AAAA-MM-DD), pagina, por_pagina, busca, ordem, direcao}; devolve {itens, meta}.
    listarPainel(params) {
      return this.api.getPagina('/api/pedidos/painel', params);
    }

    // Painel: endereço do CSV dos pedidos com os mesmos filtros da lista (valores vazios ficam de fora); o navegador baixa o arquivo.
    urlCsv(params) {
      const partes = Object.keys(params || {})
        .filter((chave) => params[chave] !== null && params[chave] !== undefined && params[chave] !== '')
        .map((chave) => encodeURIComponent(chave) + '=' + encodeURIComponent(params[chave]));
      return '/api/pedidos/painel/csv' + (partes.length ? '?' + partes.join('&') : '');
    }

    // Visão geral: pedidos pagos parados (mais de 2 dias úteis sem postagem) e pedidos com o estorno pendente; formato resumido.
    listarParados() {
      return this.api.get('/api/painel/pedidos-parados');
    }

    listarEstornosPendentes() {
      return this.api.get('/api/painel/estornos');
    }

    // Painel: o pedido completo com a linha do tempo (historico), os e-mails (notificacoes) e as ações permitidas (acoes).
    detalharPainel(id) {
      return this.api.get('/api/pedidos/painel/detalhe?id=' + encodeURIComponent(id));
    }

    // Painel: executa uma ação da máquina de estados (dados: {rastreio}, {numero, chave}, {observacao} ou {quantidade_<id do item>, observacao});
    // devolve o detalhe atualizado.
    executarAcao(acao, id, dados) {
      if (!ACOES[acao]) {
        return this.$q.reject();
      }
      return this.api.post('/api/pedidos/painel/' + acao, Object.assign({ id: id }, dados || {}));
    }

    // Botões das ações permitidas, na ordem do servidor: {acao, rotulo, icone, perigo, formulario, devolucao}.
    botoesAcoes(pedido) {
      return ((pedido && pedido.acoes) || []).filter((acao) => ACOES[acao]).map((acao) => ({
        acao: acao,
        rotulo: this.rotuloAcao(acao, pedido),
        icone: ACOES[acao].icone,
        perigo: !!ACOES[acao].perigo,
        formulario: !!ACOES[acao].formulario,
        devolucao: !!ACOES[acao].devolucao
      }));
    }

    rotuloAcao(acao, pedido) {
      const config = ACOES[acao] || {};
      return pedido.retirada && config.rotuloRetirada ? config.rotuloRetirada : config.rotulo;
    }

    // Textos do <app-modal-confirm> ({titulo, mensagem, detalhe, botao, icone, perigo}) e o toast de sucesso da ação.
    confirmacaoAcao(acao, pedido, dados) {
      const config = ACOES[acao] || {};
      const mensagem = pedido.retirada && config.mensagemRetirada ? config.mensagemRetirada : config.mensagem;
      let detalhe = config.detalhe;
      if (acao === 'cancelar' && DETALHE_CANCELAR[pedido.situacao]) {
        detalhe = DETALHE_CANCELAR[pedido.situacao] + ' ' + detalhe;
      }
      return {
        titulo: config.titulo || this.rotuloAcao(acao, pedido),
        mensagem: String(mensagem || '').replace('{id}', pedido.id).replace('{numero}', (dados && dados.numero) || ''),
        detalhe: detalhe,
        botao: this.rotuloAcao(acao, pedido),
        icone: config.icone,
        perigo: !!config.perigo,
        sucesso: config.sucesso
      };
    }

    // UUID v4 da tentativa de checkout: crypto.randomUUID quando existe (só em HTTPS/localhost), senão getRandomValues.
    gerarChave() {
      const cripto = this.$window.crypto;
      if (cripto && typeof cripto.randomUUID === 'function') {
        return cripto.randomUUID();
      }
      const bytes = new Uint8Array(BYTES_UUID);
      cripto.getRandomValues(bytes);
      bytes[6] = (bytes[6] & 0x0f) | 0x40;
      bytes[8] = (bytes[8] & 0x3f) | 0x80;
      const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
      return hex.slice(0, 8) + '-' + hex.slice(8, 12) + '-' + hex.slice(12, 16) + '-' + hex.slice(16, 20) + '-' + hex.slice(20);
    }

    // O campo com máscara guarda o DDI (55); o pedido recebe só DDD e número (10 ou 11 dígitos).
    telefoneSemDdi(digitos) {
      const numeros = String(digitos || '');
      return numeros.indexOf('55') === 0 && numeros.length >= 12 ? numeros.slice(2) : numeros;
    }

    classeSituacao(situacao) {
      return SITUACOES[situacao] || 'out';
    }

    classePagamento(situacao) {
      return PAGAMENTOS[situacao] || 'out';
    }

    classeEnvio(situacao) {
      return ENVIOS[situacao] || 'out';
    }

    // "2026-11-08 15:30:00" vira "08/11 15:30" (com ano: "08/11/2026 15:30"); a data vem no fuso da loja.
    formatarData(texto, comAno) {
      const partes = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(String(texto || ''));
      if (!partes) {
        return '';
      }
      const dia = partes[3] + '/' + partes[2] + (comAno ? '/' + partes[1] : '');
      return dia + ' ' + partes[4] + ':' + partes[5];
    }

    // Copia o texto (chave PIX): Clipboard API e, sem ela (HTTP ou navegador antigo), um campo temporário com execCommand.
    copiar(texto) {
      const navegador = this.$window.navigator;
      if (navegador.clipboard && this.$window.isSecureContext) {
        return this.$q.when(navegador.clipboard.writeText(texto)).catch(() => this.copiarComCampo(texto));
      }
      return this.copiarComCampo(texto);
    }

    copiarComCampo(texto) {
      const documento = this.$window.document;
      const campo = documento.createElement('textarea');
      campo.value = texto;
      campo.setAttribute('readonly', '');
      campo.className = 'position-fixed top-0 start-0 opacity-0';
      documento.body.appendChild(campo);
      campo.select();
      let copiou = false;
      try {
        copiou = documento.execCommand('copy');
      } catch (erro) {
        copiou = false;
      }
      documento.body.removeChild(campo);
      return copiou ? this.$q.resolve() : this.$q.reject();
    }

  }

  angular
    .module('luci.core')
    .service('PedidoService', PedidoService);
})();
