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
    4: 'out',
    5: 'ok'
  };
  const ENVIO_POSTADO = 3;
  const SITUACAO_AGUARDANDO = 1;
  // PIX automático: tipo do meio (ModelRecebimento) e situações da cobrança (ModelPagamento::SITUACAO_*).
  const PAGAMENTO_PIX_AUTOMATICO = 2;
  const PAGAMENTO_CARTAO = 3;
  const COBRANCA_AGUARDANDO = 2;
  const COBRANCA_APROVADA = 3;
  const COBRANCA_RECUSADA = 4;
  const COBRANCA_EXPIRADA = 5;
  // Selo da cobrança no painel: criando, aguardando, aprovado, cancelado, expirado e falha ao gerar.
  const COBRANCAS = {
    1: 'low',
    2: 'low',
    3: 'ok',
    4: 'out',
    5: 'out',
    6: 'orange'
  };

  // Selo do estorno da cobrança (E26): solicitando, solicitado, estornado, falha e parcial.
  const ESTORNOS = {
    1: 'low',
    2: 'orange',
    3: 'arquivado',
    4: 'out',
    5: 'orange'
  };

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
      detalhe: 'O estorno é manual: devolva {valor} ao comprador pelo banco antes; aqui só fica registrado que ele foi feito.'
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
    'estornar-devolucao': {
      rotulo: 'Estornar itens aceitos', rotuloFalha: 'Tentar estorno novamente', icone: 'bi-cash-stack', sucesso: 'Estorno dos itens registrado.',
      devolucao: true,
      mensagem: 'Estornar {valor} dos itens aceitos da devolução do pedido nº {id}?',
      detalhe: 'Pagamento pelo Mercado Pago: o reembolso parcial é pedido agora e a mesma ação pode ser repetida sem estornar duas vezes. PIX manual: devolva o valor ao cliente pelo banco antes; aqui só fica registrado.'
    },
    'trocar-devolucao': {
      rotulo: 'Criar pedido de troca', icone: 'bi-arrow-left-right', sucesso: 'Pedido de troca criado.', devolucao: true,
      mensagem: 'Criar o pedido de troca da devolução do pedido nº {id}?',
      detalhe: 'Cria um pedido novo, sem cobrança, ligado a este, e baixa agora o estoque da peça desejada (sem estoque disponível a ação é recusada). Depois siga com separar e postar nele.'
    },
    'recusar-devolucao': {
      rotulo: 'Recusar devolução', icone: 'bi-x-circle', sucesso: 'Devolução recusada.', perigo: true, devolucao: true, formulario: true,
      mensagem: 'Recusar a devolução do pedido nº {id}?',
      detalhe: 'O cliente recebe a justificativa por e-mail.'
    }
  };

  // Estorno pelo Mercado Pago (E26: PIX automático e cartão aprovados): textos do botão e da confirmação da ação estornar.
  // A situação do estorno na cobrança é a de ModelPagamento::ESTORNO_* (4 = a chamada falhou).
  const ESTORNAR_MERCADO_PAGO = {
    rotulo: 'Estornar pelo Mercado Pago', rotuloFalha: 'Tentar estorno novamente', icone: 'bi-cash-stack', perigo: true,
    sucesso: 'Estorno solicitado ao Mercado Pago.', confirmado: 'Estorno confirmado pelo Mercado Pago.',
    falha: 'O Mercado Pago não respondeu ao pedido de estorno. Tente novamente em instantes.',
    mensagem: 'Estornar o pagamento do pedido nº {id}?',
    detalhe: 'O valor de {valor} será devolvido pelo Mercado Pago ao comprador. O pagamento fica "Estorno pendente" até o Mercado Pago confirmar.'
  };
  const ESTORNO_ESTORNADO = 3;
  const ESTORNO_FALHA = 4;

  // Começo do detalhe da confirmação de cancelar, pela situação do pedido.
  const DETALHE_CANCELAR = {
    1: 'A reserva dos itens é liberada; o estoque físico não muda.',
    2: 'Os itens voltam ao estoque e o estorno fica pendente: use Estornar depois.',
    5: 'Não houve baixa de estoque; o estorno fica pendente: use Estornar depois.'
  };
  const BYTES_UUID = 16;

  // Etiqueta do Melhor Envio (E29): selo de cada situação (ModelEntrega::SITUACAO_*) e as ações da etiqueta no painel
  // (entrega.acoes, mais "gerar" quando o pedido pode ter etiqueta). caminho é o fim da rota /api/pedidos/painel/etiqueta/<caminho>.
  const ENTREGAS = {
    1: 'low',
    2: 'low',
    3: 'low',
    4: 'ok',
    5: 'ok',
    6: 'ok',
    7: 'ok',
    8: 'arquivado',
    9: 'out'
  };
  const ETIQUETAS = {
    gerar: {
      caminho: 'gerar', rotulo: 'Gerar etiqueta', icone: 'bi-upc', sucesso: 'Etiqueta gerada.', confirmar: true,
      mensagem: 'Gerar a etiqueta do pedido nº {id} no Melhor Envio?',
      detalhe: 'A etiqueta é comprada com o saldo da carteira do Melhor Envio. Com a nota fiscal registrada, ela vai na etiqueta; sem nota, vai como declaração de conteúdo.'
    },
    tentar: {
      caminho: 'gerar', rotulo: 'Tentar novamente', icone: 'bi-arrow-repeat', sucesso: 'Etiqueta gerada.', confirmar: true,
      mensagem: 'Continuar a etiqueta do pedido nº {id} de onde parou?',
      detalhe: 'O Melhor Envio é consultado antes: uma etiqueta já paga não é comprada de novo.'
    },
    imprimir: { caminho: 'imprimir', rotulo: 'Imprimir etiqueta', icone: 'bi-printer', sucesso: 'Etiqueta aberta em outra aba.' },
    rastrear: { caminho: 'rastreio', rotulo: 'Consultar rastreio', icone: 'bi-geo-alt', sucesso: 'Rastreio consultado.' },
    cancelar: {
      caminho: 'cancelar', rotulo: 'Cancelar etiqueta', icone: 'bi-x-circle', sucesso: 'Etiqueta cancelada.', perigo: true, confirmar: true,
      mensagem: 'Cancelar a etiqueta do pedido nº {id}?',
      detalhe: 'Só antes da postagem. Se já foi paga, o Melhor Envio devolve o valor à carteira depois de aprovar o cancelamento. Depois é possível gerar outra.'
    }
  };

  // Pedidos do cliente logado: criar (checkout), listar e detalhar (só os próprios), a chave de idempotência da tentativa,
  // datas para exibir e a cópia da chave PIX. Também a lista e o detalhe do painel (todos os pedidos, só administrador).
  class PedidoService {

    // Dependências injetadas pelo AngularJS.
    static get $inject() {
      return ['$q', '$window', 'ApiService'];
    }

    // Guarda o $q, o $window e o ApiService.
    constructor($q, $window, ApiService) {
      this.$q = $q;
      this.$window = $window;
      this.api = ApiService;
      this.SITUACAO_AGUARDANDO = SITUACAO_AGUARDANDO;
      this.PAGAMENTO_PIX_AUTOMATICO = PAGAMENTO_PIX_AUTOMATICO;
      this.PAGAMENTO_CARTAO = PAGAMENTO_CARTAO;
      this.COBRANCA_AGUARDANDO = COBRANCA_AGUARDANDO;
      this.COBRANCA_APROVADA = COBRANCA_APROVADA;
    }

    // Cliente (E45): pede devolução ou troca de itens. dados: {tipo, categoria, descricao, quantidade_<id do item>, variacao_<id>} e
    // fotos (até 3 arquivos). Devolve o pedido com a devolução (recibo, protocolo).
    solicitar(id, dados, fotos) {
      const formulario = new FormData();
      formulario.append('id', id);
      Object.keys(dados || {}).forEach((chave) => {
        if (dados[chave] !== null && dados[chave] !== undefined && dados[chave] !== '') {
          formulario.append(chave, dados[chave]);
        }
      });
      (fotos || []).forEach((foto) => formulario.append('fotos[]', foto));
      return this.api.postArquivos('/api/pedidos/solicitacao', formulario);
    }

    // Cliente: direito de arrependimento (desistir da compra). Devolve o pedido com a devolução (recibo, protocolo).
    arrepender(id, motivo) {
      return this.api.post('/api/pedidos/arrependimento', { id: id, motivo: motivo || null });
    }

    // Classe do selo da situação da devolução.
    classeDevolucao(situacao) {
      return DEVOLUCOES[situacao] || 'out';
    }

    // Texto dos próximos passos da devolução, para o cliente, pela situação dela e pelo envio do pedido.
    proximosPassosDevolucao(pedido) {
      const devolucao = pedido && pedido.devolucao;
      if (!devolucao) {
        return '';
      }
      if (devolucao.solicitacoes && devolucao.solicitacoes.length) {
        return this.proximosPassosPorItem(devolucao, pedido);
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

    // Próximos passos da devolução ou troca por item (E45), para o cliente.
    proximosPassosPorItem(devolucao) {
      const troca = devolucao.tipo === 2;
      if (devolucao.situacao === 5) {
        return 'Troca aprovada. Criamos o pedido de troca nº ' + devolucao.idTroca + ', sem cobrança pelo produto. Acompanhe o envio nele.';
      }
      if (devolucao.situacao === 1) {
        return 'Envie os itens à loja (fale com a loja pelos contatos do rodapé para combinar o envio). Depois de receber e conferir, a loja '
          + (troca ? 'aprova a troca e envia a peça nova.' : 'devolve o valor dos itens aceitos pelo mesmo meio de pagamento.');
      }
      if (devolucao.situacao === 2) {
        return 'A loja recebeu os itens e está conferindo.';
      }
      if (devolucao.situacao === 3) {
        if (troca) {
          return 'Conferência concluída. A loja vai criar o pedido de troca e avisar você.';
        }
        if (devolucao.estorno === 2) {
          return 'Conferência concluída. O valor de ' + this.formatarReais(devolucao.valorEstornado) + ' foi estornado.';
        }
        return 'Conferência concluída. O valor de ' + this.formatarReais(devolucao.valorEstornar) + ' será devolvido pelo mesmo meio de pagamento.';
      }
      return 'A loja não pôde aceitar a solicitação. Em caso de dúvida, fale com a loja citando o protocolo.';
    }

    // dados: {chave, nome, email, telefone, cpf, recebimento, frete, cep, logradouro, numero, complemento, bairro, cidade, uf}.
    criar(dados) {
      return this.api.post('/api/pedidos/criar', dados);
    }

    // Pedidos do cliente logado.
    listar() {
      return this.api.get('/api/pedidos').then((pedidos) => pedidos || []);
    }

    // Um pedido do cliente logado.
    detalhe(id) {
      return this.api.get('/api/pedidos/detalhe?id=' + encodeURIComponent(id));
    }

    // PIX automático do pedido: {situacao, situacaoDescricao, regeravel, copiaCola, valor, expiraEm, pedidoSituacao}, só do
    // banco da loja (sem chamar o Mercado Pago).
    pagamento(id) {
      return this.api.get('/api/pedidos/pagamento?id=' + encodeURIComponent(id));
    }

    // "Gerar PIX novamente": a loja repete a criação com a mesma idempotência (nunca cria um segundo PIX).
    gerarPix(id) {
      return this.api.post('/api/pedidos/pix', { id: id });
    }

    // Diz se o pedido foi pago por PIX automático.
    isPixAutomatico(pedido) {
      return !!pedido && pedido.pagamentoTipo === PAGAMENTO_PIX_AUTOMATICO;
    }

    // Cartão (E25): "Tentar outro cartão" no mesmo pedido; dados = os campos cartao_* do Brick (PagamentoService.dadosCartao).
    // Devolve a cobrança nova {situacao, situacaoDescricao, bandeira, final, parcelas, mensagem, pedidoSituacao}.
    pagarCartao(id, dados) {
      return this.api.post('/api/pedidos/cartao', Object.assign({ id: id }, dados || {}));
    }

    // Diz se o pedido foi pago por cartão.
    isCartao(pedido) {
      return !!pedido && pedido.pagamentoTipo === PAGAMENTO_CARTAO;
    }

    // Cobrança de cartão encerrada sem aprovação (recusada ou expirada): o cliente pode tentar outro cartão no prazo.
    isCartaoRecusado(cobranca) {
      return !!cobranca && cobranca.cartao && (cobranca.situacao === COBRANCA_RECUSADA || cobranca.situacao === COBRANCA_EXPIRADA);
    }

    // "Visa final 1234 · 3x": a bandeira, o final e as parcelas, só com o que existe.
    resumoCartao(cobranca) {
      if (!cobranca || !cobranca.cartao) {
        return '';
      }
      const partes = [];
      if (cobranca.bandeira) {
        partes.push(cobranca.bandeira.charAt(0).toUpperCase() + cobranca.bandeira.slice(1) + (cobranca.final ? ' final ' + cobranca.final : ''));
      } else if (cobranca.final) {
        partes.push('Final ' + cobranca.final);
      }
      if (cobranca.parcelas) {
        partes.push(cobranca.parcelas === 1 ? 'à vista' : cobranca.parcelas + 'x');
      }
      return partes.join(' · ');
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

    // Pedidos com estorno pendente, para a Visão geral.
    listarEstornosPendentes() {
      return this.api.get('/api/painel/estornos');
    }

    // Painel: o pedido completo com a linha do tempo (historico), os e-mails (notificacoes) e as ações permitidas (acoes).
    detalharPainel(id) {
      return this.api.get('/api/pedidos/painel/detalhe?id=' + encodeURIComponent(id));
    }

    // Painel, PIX automático: relê a cobrança no Mercado Pago e aplica o resultado como o webhook; devolve o detalhe atualizado.
    consultarPagamento(id) {
      return this.api.post('/api/pedidos/painel/consultar-pagamento', { id: id });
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

    // Texto do botão da ação do painel (o estorno muda no Mercado Pago).
    rotuloAcao(acao, pedido) {
      if (acao === 'estornar' && this.isEstornoMercadoPago(pedido)) {
        return pedido.cobranca.estornoSituacao === ESTORNO_FALHA ? ESTORNAR_MERCADO_PAGO.rotuloFalha : ESTORNAR_MERCADO_PAGO.rotulo;
      }
      if (acao === 'estornar-devolucao' && pedido.devolucao && pedido.devolucao.estorno === 3) {
        return ACOES[acao].rotuloFalha;
      }
      const config = ACOES[acao] || {};
      return pedido.retirada && config.rotuloRetirada ? config.rotuloRetirada : config.rotulo;
    }

    // O estorno deste pedido vai para o Mercado Pago (cobrança aprovada no provedor); senão é manual.
    isEstornoMercadoPago(pedido) {
      return !!pedido && !!pedido.cobranca && !!pedido.cobranca.estornavel;
    }

    // Toast depois da ação: no estorno pelo Mercado Pago, o resultado da chamada (confirmado, solicitado ou falha).
    avisoAcao(acao, atualizado, textos) {
      const cobranca = atualizado && atualizado.cobranca;
      if (acao === 'estornar' && cobranca && cobranca.estornavel) {
        if (cobranca.estornoSituacao === ESTORNO_FALHA) {
          return { texto: ESTORNAR_MERCADO_PAGO.falha, tipo: 'erro' };
        }
        if (cobranca.estornoSituacao === ESTORNO_ESTORNADO) {
          return { texto: ESTORNAR_MERCADO_PAGO.confirmado, tipo: 'sucesso' };
        }
        return { texto: ESTORNAR_MERCADO_PAGO.sucesso, tipo: 'sucesso' };
      }
      return { texto: textos.sucesso, tipo: 'sucesso' };
    }

    // Textos do <app-modal-confirm> ({titulo, mensagem, detalhe, botao, icone, perigo}) e o toast de sucesso da ação.
    confirmacaoAcao(acao, pedido, dados) {
      let config = ACOES[acao] || {};
      if (acao === 'estornar' && this.isEstornoMercadoPago(pedido)) {
        config = ESTORNAR_MERCADO_PAGO;
      }
      const mensagem = pedido.retirada && config.mensagemRetirada ? config.mensagemRetirada : config.mensagem;
      let detalhe = config.detalhe;
      if (acao === 'cancelar' && DETALHE_CANCELAR[pedido.situacao]) {
        detalhe = DETALHE_CANCELAR[pedido.situacao] + ' ' + detalhe;
      }
      if (acao === 'estornar') {
        const valor = this.isEstornoMercadoPago(pedido) ? pedido.cobranca.valor : pedido.total;
        detalhe = String(detalhe || '').replace('{valor}', this.formatarReais(valor));
      }
      let texto = mensagem;
      if (acao === 'estornar-devolucao') {
        texto = String(mensagem || '').replace('{valor}', this.formatarReais(pedido.devolucao.valorEstornar - pedido.devolucao.valorEstornado));
      }
      return {
        titulo: config.titulo || this.rotuloAcao(acao, pedido),
        mensagem: String(texto || '').replace('{id}', pedido.id).replace('{numero}', (dados && dados.numero) || ''),
        detalhe: detalhe,
        botao: this.rotuloAcao(acao, pedido),
        icone: config.icone,
        perigo: !!config.perigo,
        sucesso: config.sucesso
      };
    }

    // Etiqueta (E29): pode gerar quando o pedido aceita postagem, não é retirada e não tem etiqueta ativa.
    podeGerarEtiqueta(pedido) {
      const entrega = pedido && pedido.entrega;
      return !!pedido && pedido.etiquetaLigada !== false && !pedido.retirada && (pedido.acoes || []).indexOf('postar') >= 0 && (!entrega || entrega.situacao === 8);
    }

    // Botões da etiqueta: "gerar" (sem etiqueta ativa) e as ações que o servidor permite agora (entrega.acoes).
    botoesEtiqueta(pedido) {
      const acoes = this.podeGerarEtiqueta(pedido) ? ['gerar'] : (((pedido && pedido.entrega) || {}).acoes || []);
      return acoes.filter((acao) => ETIQUETAS[acao]).map((acao) => ({
        acao: acao,
        rotulo: ETIQUETAS[acao].rotulo,
        icone: ETIQUETAS[acao].icone,
        perigo: !!ETIQUETAS[acao].perigo,
        confirmar: !!ETIQUETAS[acao].confirmar
      }));
    }

    // Textos do <app-modal-confirm> da ação da etiqueta e o toast de sucesso.
    confirmacaoEtiqueta(acao, pedido) {
      const config = ETIQUETAS[acao] || {};
      return {
        titulo: config.rotulo,
        mensagem: String(config.mensagem || '').replace('{id}', pedido.id),
        detalhe: config.detalhe,
        botao: config.rotulo,
        icone: config.icone,
        perigo: !!config.perigo,
        sucesso: config.sucesso
      };
    }

    // Painel: executa a ação da etiqueta (dados: {servico} ao gerar); devolve o detalhe do pedido atualizado.
    executarEtiqueta(acao, id, dados) {
      if (!ETIQUETAS[acao]) {
        return this.$q.reject();
      }
      return this.api.post('/api/pedidos/painel/etiqueta/' + ETIQUETAS[acao].caminho, Object.assign({ id: id }, dados || {}));
    }

    // Classe do selo da situação da entrega.
    classeEntrega(situacao) {
      return ENTREGAS[situacao] || 'low';
    }

    // Cliente: o pedido depois de conferir o rastreio no Melhor Envio (a loja limita a frequência da consulta).
    rastreio(id) {
      return this.api.get('/api/pedidos/rastreio?id=' + encodeURIComponent(id));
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

    // Classe do selo da situação do pedido.
    classeSituacao(situacao) {
      return SITUACOES[situacao] || 'out';
    }

    // Classe do selo da situação do pagamento.
    classePagamento(situacao) {
      return PAGAMENTOS[situacao] || 'out';
    }

    // Classe do selo da situação do envio.
    classeEnvio(situacao) {
      return ENVIOS[situacao] || 'out';
    }

    // Classe do selo da situação da cobrança.
    classeCobranca(situacao) {
      return COBRANCAS[situacao] || 'out';
    }

    // Classe do selo da situação do estorno.
    classeEstorno(situacao) {
      return ESTORNOS[situacao] || 'low';
    }

    // Cupons (E52, painel do Dono): lista e usos paginados no servidor, salvar (sem id cadastra) e excluir (409 se já usado).
    listarCupons(params) {
      return this.api.getPagina('/api/cupons', params);
    }

    // Cadastra ou altera o cupom.
    salvarCupom(cupom) {
      return this.api.post('/api/cupons/salvar', cupom);
    }

    // Exclui o cupom.
    removerCupom(cupom) {
      return this.api.post('/api/cupons/remover', { id: cupom.id });
    }

    // Usos do cupom, paginados no servidor.
    listarResgates(idCupom, params) {
      return this.api.getPagina('/api/cupons/resgates', Object.assign({ id: idCupom }, params));
    }

    // Promoções automáticas (E53, painel do Dono): lista paginada no servidor, salvar (sem id cadastra) e excluir.
    listarPromocoes(params) {
      return this.api.getPagina('/api/promocoes', params);
    }

    // Cadastra ou altera a promoção.
    salvarPromocao(promocao) {
      return this.api.post('/api/promocoes/salvar', promocao);
    }

    // Exclui a promoção.
    removerPromocao(promocao) {
      return this.api.post('/api/promocoes/remover', { id: promocao.id });
    }

    // Selo da situação calculada da promoção (ativa, agendada, vencida, inativa).
    classePromocao(situacao) {
      return { ativa: 'ok', agendada: 'orange', vencida: 'out', inativa: 'out' }[situacao] || 'out';
    }

    // Selo da situação calculada do cupom (ativo, agendado, vencido, esgotado, inativo).
    classeCupom(situacao) {
      return { ativo: 'ok', agendado: 'orange', vencido: 'out', esgotado: 'low', inativo: 'out' }[situacao] || 'out';
    }

    // Valor do cupom para a tabela: "10%", "R$ 15,00" ou "Frete grátis".
    valorCupom(cupom) {
      if (cupom.tipo === 1) {
        return String(cupom.valor).replace('.', ',') + '%';
      }
      if (cupom.tipo === 2) {
        return this.formatarReais(cupom.valor);
      }
      return 'Frete grátis';
    }

    // Formata um valor em reais (R$ 1.234,56).
    formatarReais(valor) {
      return Number(valor || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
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

    // Copia o texto por um campo temporário e execCommand, quando não há Clipboard API.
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
