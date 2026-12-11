(() => {
  'use strict';

  // Conta do cliente na loja: quem está logado, o reenvio do link de confirmação do e-mail, a alteração dos dados, da senha e do e-mail
  // e os endereços salvos (até 5, um padrão).
  // Entrar, cadastrar, sair e confirmar são formulários nativos (POST com <app-campo-csrf>).
  class ClienteService {

    // Dependências injetadas pelo AngularJS.
    static get $inject() {
      return ['ApiService'];
    }

    // Guarda o ApiService.
    constructor(ApiService) {
      this.api = ApiService;
    }

    // Cliente logado ({id, nome, email, verificado...}); sem login a API responde 401 (sem criar sessão) e a promessa falha.
    atual() {
      return this.api.get('/api/clientes/atual');
    }

    // Pede novo link de confirmação do e-mail.
    reenviarVerificacao() {
      return this.api.post('/api/clientes/reenviar-verificacao', {});
    }

    // Altera nome e telefone (só dígitos com DDD, ou null); devolve o cliente atualizado.
    alterarDados(dados) {
      return this.api.post('/api/clientes/alterar-dados', dados);
    }

    // Troca a senha (exige a atual); os outros navegadores são desconectados e este continua logado. Sem conteúdo na resposta.
    alterarSenha(dados) {
      return this.api.post('/api/clientes/alterar-senha', dados);
    }

    // Pede a troca do e-mail: o link vai para o novo endereço e a troca só vale depois do clique. Sem conteúdo na resposta.
    alterarEmail(dados) {
      return this.api.post('/api/clientes/alterar-email', dados);
    }

    // Endereço do arquivo JSON com os dados do cliente (download pelo navegador, com a sessão do cookie).
    urlExportar() {
      return '/api/clientes/exportar';
    }

    // Exclui a conta (anonimiza): {senha_atual, confirmacao: 'EXCLUIR'}. Sem conteúdo; a sessão é encerrada. 422 com pedido em andamento.
    excluirConta(dados) {
      return this.api.post('/api/clientes/excluir', dados);
    }

    // Newsletter (E55): {situacao: 'nao' | 'pendente' | 'inscrito', desde} do e-mail da conta.
    situacaoNewsletter() {
      return this.api.get('/api/newsletter/situacao');
    }

    // Liga ou desliga o recebimento (ativo true/false) e devolve a situação nova; 403 com e-mail não confirmado.
    alterarNewsletter(ativo) {
      return this.api.post('/api/newsletter/preferencia', { ativo: ativo ? 'sim' : 'nao' });
    }

    // Atendimento (E58): chamados do cliente logado. Lista resumida, detalhe com as mensagens (`loja: true` = resposta da loja),
    // abrir ({assunto, categoria, id_pedido?, texto}), responder (reabre o encerrado de até 7 dias) e encerrar (sem conteúdo).
    listarChamados() {
      return this.api.get('/api/chamados').then((lista) => lista || []);
    }

    // Detalhe de um chamado do cliente.
    detalharChamado(id) {
      return this.api.get('/api/chamados/detalhe?id=' + encodeURIComponent(id));
    }

    // Abre um chamado.
    abrirChamado(dados) {
      return this.api.post('/api/chamados/abrir', dados);
    }

    // Responde um chamado do cliente.
    responderChamado(id, texto) {
      return this.api.post('/api/chamados/responder', { id: id, texto: texto });
    }

    // Encerra um chamado do cliente.
    encerrarChamado(id) {
      return this.api.post('/api/chamados/encerrar', { id: id });
    }

    // Atendimento no painel (E58, área "atendimento"): fila paginada no servidor (params {pagina, por_pagina, busca, ordem, direcao,
    // situacao 1 a 3, vencido 1}) com {itens, meta}, detalhe com as mensagens (a da loja leva o nome do administrador), responder
    // (a loja; chamado encerrado = 422), encerrar (sem conteúdo) e os urgentes da Visão geral (aguardando com prazo vencido ou até amanhã).
    listarChamadosPainel(params) {
      return this.api.getPagina('/api/chamados/painel', params);
    }

    // Detalhe de um chamado no painel.
    detalharChamadoPainel(id) {
      return this.api.get('/api/chamados/painel/detalhe?id=' + encodeURIComponent(id));
    }

    // Responde um chamado como a loja.
    responderChamadoPainel(id, texto) {
      return this.api.post('/api/chamados/painel/responder', { id: id, texto: texto });
    }

    // Encerra um chamado no painel.
    encerrarChamadoPainel(id) {
      return this.api.post('/api/chamados/painel/encerrar', { id: id });
    }

    // Chamados que pedem atenção primeiro (urgentes), para a Visão geral.
    listarChamadosUrgentes() {
      return this.api.get('/api/painel/atendimento').then((lista) => lista || []);
    }

    // Selo da situação (app-status) e destaque do prazo: vencido = vermelho, vence hoje ou amanhã = laranja.
    classeChamado(situacao) {
      return { 1: 'orange', 2: 'ok', 3: 'out' }[situacao] || 'out';
    }

    // Classe do selo do prazo do chamado (vencido ou perto de vencer).
    classePrazo(chamado) {
      if (chamado.vencido) {
        return 'prazo-vencido';
      }
      if (chamado.diasRestantes !== null && chamado.diasRestantes !== undefined && chamado.diasRestantes <= 1) {
        return 'prazo-perto';
      }
      return '';
    }

    // Texto do prazo do chamado em dias.
    textoPrazo(chamado) {
      if (chamado.diasRestantes === null || chamado.diasRestantes === undefined) {
        return '';
      }
      if (chamado.vencido) {
        return 'Vencido';
      }
      if (chamado.diasRestantes <= 0) {
        return 'Vence hoje';
      }
      if (chamado.diasRestantes === 1) {
        return 'Vence amanhã';
      }
      return 'Vence em ' + chamado.diasRestantes + ' dias';
    }

    // Endereços salvos do cliente, o padrão primeiro: [{id, apelido, cep, logradouro, numero, complemento, bairro, cidade, uf, padrao}].
    listarEnderecos() {
      return this.api.get('/api/enderecos').then((lista) => lista || []);
    }

    // Sem id cadastra (422 no 6º); com id altera o próprio endereço. Devolve o endereço salvo.
    salvarEndereco(endereco) {
      const dados = {
        apelido: endereco.apelido || null,
        cep: endereco.cep,
        logradouro: endereco.logradouro,
        numero: endereco.numero,
        complemento: endereco.complemento || null,
        bairro: endereco.bairro,
        cidade: endereco.cidade,
        uf: endereco.uf,
        padrao: endereco.padrao ? 1 : 0
      };
      if (endereco.id) {
        dados.id = endereco.id;
      }
      return this.api.post('/api/enderecos/salvar', dados);
    }

    // Exclui o endereço salvo.
    removerEndereco(endereco) {
      return this.api.post('/api/enderecos/remover', { id: endereco.id });
    }

    // "Rua X, 123 - apto 2 - Bairro, Cidade/UF - CEP 00000-000"
    resumoEndereco(e) {
      const cep = String(e.cep || '');
      const cepFormatado = cep.length === 8 ? cep.slice(0, 5) + '-' + cep.slice(5) : cep;
      const rua = e.logradouro + ', ' + e.numero + (e.complemento ? ' - ' + e.complemento : '');
      return rua + ' - ' + e.bairro + ', ' + e.cidade + '/' + e.uf + ' - CEP ' + cepFormatado;
    }

    // Painel: lista paginada no servidor (pagina, por_pagina, busca, ordem, direcao, verificado = 'sim' | 'nao') → {itens, meta}; cada
    // cliente traz quantidadePedidos, totalPago (reais) e ultimoPedidoEm.
    listarPainel(params) {
      return this.api.getPagina('/api/clientes/painel', params);
    }

    // Painel: a conta do cliente e os pedidos dele (resumidos). Consultar grava "cliente.ver" na auditoria.
    detalharPainel(id) {
      return this.api.get('/api/clientes/painel/detalhe?id=' + encodeURIComponent(id));
    }

    // Painel: reenvia o link de confirmação do e-mail (422 já confirmado, 429 link recente). Sem conteúdo na resposta.
    reenviarPainel(id) {
      return this.api.post('/api/clientes/painel/reenviar', { id: id });
    }

    // Newsletter (E55, painel do Dono): lista paginada no servidor (situacao 1 a 3, busca no e-mail, ordem, direcao) → {itens, meta}.
    listarNewsletter(params) {
      return this.api.getPagina('/api/newsletter', params);
    }

    // Cartões de resumo: [{nome, quantidade}] de confirmados, pendentes e descadastrados, nessa ordem.
    resumoNewsletter() {
      return this.api.get('/api/newsletter/resumo');
    }

    // Descadastra a inscrição pendente ou confirmada (o titular pediu por outro canal); responde a linha atualizada.
    descadastrarNewsletter(id) {
      return this.api.post('/api/newsletter/descadastrar', { id: id });
    }

    // Campanhas de e-mail (E56, painel do Dono): lista paginada (busca no assunto, ordem, direcao) → {itens, meta}.
    listarCampanhas(params) {
      return this.api.getPagina('/api/campanhas', params);
    }

    // Prévia do público: {nome, quantidade} de quem receberia agora (só inscrição confirmada).
    previaCampanha(segmento) {
      return this.api.get('/api/campanhas/previa?segmento=' + encodeURIComponent(segmento));
    }

    // Sem id cadastra um rascunho; com id altera o próprio (só em rascunho).
    salvarCampanha(campanha) {
      return this.api.post('/api/campanhas/salvar', campanha);
    }

    // Inicia o envio da campanha.
    iniciarCampanha(id) {
      return this.api.post('/api/campanhas/iniciar', { id: id });
    }

    // Cancela a campanha.
    cancelarCampanha(id) {
      return this.api.post('/api/campanhas/cancelar', { id: id });
    }

    // "Processar agora" (D28): roda as tarefas (pedidos vencidos, carrinho abandonado, campanhas) → contagens do resumo.
    processarAgora() {
      return this.api.post('/api/tarefas/processar-agora', {});
    }

    // Endereço do CSV com os mesmos filtros e a mesma ordem da lista (o navegador baixa; a sessão vai pelo cookie).
    urlCsvNewsletter(params) {
      const partes = Object.keys(params || {})
        .filter((chave) => params[chave] !== null && params[chave] !== undefined && params[chave] !== '')
        .map((chave) => encodeURIComponent(chave) + '=' + encodeURIComponent(params[chave]));
      return '/api/newsletter/csv' + (partes.length ? '?' + partes.join('&') : '');
    }

    // Primeiro nome do cliente, para a saudação.
    primeiroNome(cliente) {
      const nome = String((cliente && cliente.nome) || '').trim();
      return nome.split(/\s+/)[0] || 'Minha conta';
    }

    // Caminho atual para o ?voltar= dos links de entrar e cadastro; nas telas de acesso não há para onde voltar.
    voltarAtual(local) {
      if (local.pathname.indexOf('/conta/') === 0) {
        return '';
      }
      return local.pathname + local.search;
    }

  }

  angular
    .module('luci.core')
    .service('ClienteService', ClienteService);
})();
