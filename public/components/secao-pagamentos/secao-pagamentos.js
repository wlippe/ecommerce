(() => {
  'use strict';

  // <app-secao-pagamentos ativa="secao === 'pagamentos'" contas recebimentos mercado-pago="{configurado, sandbox, webhook}" on-abrir-pedido="fn(id)" on-salvar-conta="fn(conta)" on-excluir-conta="fn(conta)"
  // on-salvar-recebimento="fn(recebimento)" on-excluir-recebimento="fn(recebimento)" on-aviso="fn(tipo, texto)">: seção
  // Pagamentos do painel, com as tabelas de meios de pagamento e de contas bancárias (busca, ordenação e paginação) e os
  // modais de Adicionar/Editar (o PIX automático não usa conta e mostra se o Mercado Pago e o webhook estão configurados e o ambiente; prazo e desconto por meio; parcelas e valor mínimo da parcela só no cartão, que mostra também se a Public Key está configurada) e o card de histórico de transações (<app-historico-pagamentos>). Salvar devolve a promessa do container; excluir só avisa o container, que pede a confirmação.
  const LIMITE_INSTRUCOES = 500;
  const ORDEM_MAXIMA = 99;

  angular
    .module('luci.secao-pagamentos', ['luci.core', 'luci.modal', 'luci.status'])
    .component('appSecaoPagamentos', {
      templateUrl: '/public/components/secao-pagamentos/secao-pagamentos.html',
      bindings: {
        ativa: '<',
        onAbrirPedido: '&',
        contas: '<',
        recebimentos: '<',
        mercadoPago: '<',
        onSalvarConta: '&',
        onExcluirConta: '&',
        onSalvarRecebimento: '&',
        onExcluirRecebimento: '&',
        onAviso: '&'
      },
      controller: 'SecaoPagamentosController'
    });

  class SecaoPagamentosController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$q', 'EstoqueService', 'PagamentoService', 'PAINEL_CONFIG'];
    }

    // Guarda os serviços e inicia as tabelas de contas e meios de pagamento.
    constructor($q, EstoqueService, PagamentoService, PAINEL_CONFIG) {
      this.$q = $q;
      this.estoqueService = EstoqueService;
      this.pagamentoService = PagamentoService;
      this.porPagina = PAINEL_CONFIG.porPagina;
      this.CHAVE_CPF = PagamentoService.CHAVE_CPF;
      this.CHAVE_CNPJ = PagamentoService.CHAVE_CNPJ;
      this.CHAVE_EMAIL = PagamentoService.CHAVE_EMAIL;
      this.CHAVE_TELEFONE = PagamentoService.CHAVE_TELEFONE;
      this.CHAVE_ALEATORIA = PagamentoService.CHAVE_ALEATORIA;
      this.tiposChave = PagamentoService.tiposChave;
      this.tipos = PagamentoService.tipos;
      this.limiteInstrucoes = LIMITE_INSTRUCOES;
      this.descontoMaximo = PagamentoService.DESCONTO_MAXIMO;
      // Estado de cada tabela: busca, ordem, página e as linhas da página atual.
      this.tabelas = {
        recebimentos: this.novaTabela('nome', [
          { campo: 'nome', rotulo: 'Nome', valor: (r) => r.nome },
          { campo: 'conta', rotulo: 'Conta', valor: (r) => r.contaTexto },
          { campo: 'ordem', rotulo: 'Ordem', valor: (r) => r.ordem },
          { campo: 'ativo', rotulo: 'Situação', valor: (r) => (r.ativo ? 1 : 0) }
        ]),
        contas: this.novaTabela('titular', [
          { campo: 'titular', rotulo: 'Titular', valor: (c) => c.titular },
          { campo: 'banco', rotulo: 'Banco', valor: (c) => c.banco },
          { campo: 'chave', rotulo: 'Chave PIX', valor: (c) => c.chaveTexto },
          { campo: 'ativo', rotulo: 'Situação', valor: (c) => (c.ativo ? 1 : 0) }
        ])
      };
      this.opcoesConta = [];
      this.modalConta = false;
      this.modalRecebimento = false;
      this.salvando = false;
      this.formConta = this.novoFormConta();
      this.formRecebimento = this.novoFormRecebimento();
    }

    // Estado inicial de uma tabela do card (busca, ordem, página e linhas).
    novaTabela(campoBusca, colunas) {
      return { campoBusca: campoBusca, colunas: colunas, filtro: { termo: '' }, ordem: null, pagina: 1, totalPaginas: 1, lista: [], linhas: [] };
    }

    // Prepara as linhas das tabelas quando contas ou meios de pagamento mudam.
    $onChanges(mudancas) {
      if (mudancas.contas) {
        const contas = this.contas || [];
        this.tabelas.contas.lista = contas.map((c) => Object.assign({}, c, {
          documentoTexto: this.pagamentoService.formatarDocumento(c.documento),
          chaveTexto: this.pagamentoService.formatarChave(c.tipoChave, c.chave),
          agenciaTexto: this.textoAgencia(c)
        }));
        this.opcoesConta = contas.map((c) => ({ id: c.id, rotulo: this.rotuloConta(c) + (c.ativo ? '' : ' (desativada)') }));
        this.aplicar('contas');
      }
      if (mudancas.contas || mudancas.recebimentos) {
        this.tabelas.recebimentos.lista = (this.recebimentos || []).map((r) => Object.assign({}, r, {
          contaTexto: r.tipo === this.pagamentoService.TIPO_PIX_MANUAL ? this.textoConta(r.idConta) : 'Mercado Pago'
        }));
        this.aplicar('recebimentos');
      }
    }

    // Texto da conta no select de meios: titular e banco.
    rotuloConta(conta) {
      return conta.titular + ' · ' + conta.banco;
    }

    // Texto de agência e conta para a tabela, só com o que estiver preenchido.
    textoAgencia(conta) {
      const partes = [];
      if (conta.agencia) {
        partes.push('Ag. ' + conta.agencia);
      }
      if (conta.numero) {
        partes.push('Conta ' + conta.numero);
      }
      return partes.join(' · ');
    }

    // Rótulo da conta bancária do meio de pagamento ("Sem conta" se não houver).
    textoConta(idConta) {
      const conta = (this.contas || []).find((c) => c.id === idConta);
      return conta ? this.rotuloConta(conta) : 'Sem conta';
    }

    // Guarda o termo da busca e volta para a primeira página.
    filtrar(tabela, filtro) {
      this.tabelas[tabela].filtro = filtro;
      this.tabelas[tabela].pagina = 1;
      this.aplicar(tabela);
    }

    // Alterna a ordenação pela coluna e volta para a primeira página.
    ordenarPor(tabela, campo) {
      this.tabelas[tabela].ordem = this.estoqueService.alternarOrdem(this.tabelas[tabela].ordem, campo);
      this.tabelas[tabela].pagina = 1;
      this.aplicar(tabela);
    }

    // Vai para a página pedida.
    irParaPagina(tabela, pagina) {
      this.tabelas[tabela].pagina = pagina;
      this.aplicar(tabela);
    }

    // Ícone do cabeçalho conforme o sentido da ordenação da coluna.
    iconeOrdem(tabela, campo) {
      return this.estoqueService.iconeOrdem(this.tabelas[tabela].ordem, campo);
    }

    // Valor de aria-sort do cabeçalho da coluna.
    ariaOrdem(tabela, campo) {
      return this.estoqueService.ariaOrdem(this.tabelas[tabela].ordem, campo);
    }

    // Filtra, ordena e pagina a tabela indicada.
    aplicar(nome) {
      const tabela = this.tabelas[nome];
      let lista = this.estoqueService.filtrar(tabela.lista, tabela.filtro, tabela.campoBusca);
      if (tabela.ordem) {
        const coluna = tabela.colunas.find((c) => c.campo === tabela.ordem.campo);
        lista = this.estoqueService.ordenar(lista, coluna.valor, tabela.ordem.crescente);
      }
      const resultado = this.estoqueService.paginar(lista, tabela.pagina, this.porPagina);
      tabela.linhas = resultado.itens;
      tabela.pagina = resultado.pagina;
      tabela.totalPaginas = resultado.totalPaginas;
    }

    // Formulário vazio de conta bancária.
    novoFormConta() {
      return { id: null, titular: '', documento: null, banco: '', agencia: '', numero: '', tipoChave: this.CHAVE_CPF, chave: null, ativo: true };
    }

    // Formulário vazio de meio de pagamento, com os padrões do tipo PIX manual.
    novoFormRecebimento() {
      return {
        id: null,
        tipo: this.pagamentoService.TIPO_PIX_MANUAL,
        nome: '',
        instrucoes: '',
        ordem: 0,
        idConta: null,
        ativo: false,
        expiracao: this.pagamentoService.limitesExpiracao(this.pagamentoService.TIPO_PIX_MANUAL).padrao,
        desconto: null,
        parcelas: 1,
        parcelaMinima: null
      };
    }

    // Abre o modal para cadastrar uma conta.
    novaConta() {
      this.formConta = this.novoFormConta();
      this.modalConta = true;
    }

    // O lápis sempre envia o id: a edição altera o próprio registro.
    editarConta(conta) {
      this.formConta = {
        id: conta.id,
        titular: conta.titular,
        documento: conta.documento,
        banco: conta.banco,
        agencia: conta.agencia || '',
        numero: conta.numero || '',
        tipoChave: conta.tipoChave,
        chave: conta.chave,
        ativo: !!conta.ativo
      };
      this.modalConta = true;
    }

    // Limpa a chave PIX quando o tipo muda, pois a máscara é outra.
    trocarTipoChave() {
      this.formConta = Object.assign({}, this.formConta, { chave: null });
    }

    // Fecha o modal da conta e zera o formulário.
    fecharConta() {
      this.modalConta = false;
      this.formConta = this.novoFormConta();
    }

    // Abre o modal para cadastrar um meio de pagamento.
    novoRecebimento() {
      this.formRecebimento = this.novoFormRecebimento();
      this.modalRecebimento = true;
    }

    // Abre o modal com os dados do meio escolhido (o id vai junto: a edição altera o próprio registro).
    editarRecebimento(recebimento) {
      this.formRecebimento = {
        id: recebimento.id,
        tipo: recebimento.tipo,
        nome: recebimento.nome,
        instrucoes: recebimento.instrucoes || '',
        ordem: recebimento.ordem,
        idConta: recebimento.idConta,
        ativo: !!recebimento.ativo,
        expiracao: recebimento.expiracao,
        desconto: recebimento.desconto || null,
        parcelas: recebimento.parcelas,
        parcelaMinima: recebimento.parcelaMinima || null
      };
      this.modalRecebimento = true;
    }

    // Limites de prazo para pagar do tipo de meio escolhido.
    limites() {
      return this.pagamentoService.limitesExpiracao(this.formRecebimento.tipo);
    }

    // Tipo novo: o prazo volta ao padrão dele (o PIX automático exige no mínimo 30 minutos e no máximo 24 horas); fora do
    // cartão, as parcelas voltam a 1.
    trocarTipoRecebimento() {
      const mudancas = { expiracao: this.limites().padrao };
      if (!this.isCartao()) {
        mudancas.parcelas = 1;
        mudancas.parcelaMinima = null;
      }
      this.formRecebimento = Object.assign({}, this.formRecebimento, mudancas);
    }

    // Fecha o modal do meio de pagamento e zera o formulário.
    fecharRecebimento() {
      this.modalRecebimento = false;
      this.formRecebimento = this.novoFormRecebimento();
    }

    // Confere o básico antes de enviar; o servidor valida tudo de novo (inclusive os dígitos do CPF/CNPJ).
    validarConta() {
      const form = this.formConta;
      const documento = form.documento || '';
      if (!(form.titular || '').trim()) {
        return 'Informe o titular da conta.';
      }
      if (documento.length !== 11 && documento.length !== 14) {
        return 'Informe o CPF (11 números) ou o CNPJ (14 números) do titular.';
      }
      if (!(form.banco || '').trim()) {
        return 'Informe o banco.';
      }
      if (!form.chave) {
        return 'Informe a chave PIX.';
      }
      return null;
    }

    // Confere o básico do meio antes de enviar; devolve a mensagem de erro ou nada.
    validarRecebimento() {
      const form = this.formRecebimento;
      const conta = (this.contas || []).find((c) => c.id === form.idConta);
      if (!(form.nome || '').trim()) {
        return 'Informe o nome exibido ao cliente.';
      }
      if (!Number.isInteger(form.ordem) || form.ordem < 0 || form.ordem > ORDEM_MAXIMA) {
        return 'Informe a ordem de 0 a ' + ORDEM_MAXIMA + '.';
      }
      const limites = this.limites();
      if (!Number.isInteger(form.expiracao) || form.expiracao < limites.minimo || form.expiracao > limites.maximo) {
        return 'Informe o prazo para pagar de ' + limites.minimo + ' a ' + limites.maximo + ' minutos.';
      }
      if (form.desconto !== null && (form.desconto < 0 || form.desconto > this.descontoMaximo)) {
        return 'Informe o desconto de 0 a ' + this.descontoMaximo + '%.';
      }
      if (form.ativo && form.tipo === this.pagamentoService.TIPO_PIX_MANUAL && !(conta && conta.ativo)) {
        return 'Para ativar o PIX, escolha uma conta bancária ativa.';
      }
      if (form.ativo && this.isAutomatico() && !(this.mercadoPago && this.mercadoPago.configurado)) {
        return 'Configure o Mercado Pago no config.php antes de ativar o PIX automático.';
      }
      if (this.isCartao() && (!Number.isInteger(form.parcelas) || form.parcelas < 1 || form.parcelas > 12)) {
        return 'Informe de 1 a 12 parcelas.';
      }
      if (form.ativo && this.isCartao() && !(this.mercadoPago && this.mercadoPago.cartao)) {
        return 'Configure o Access Token e a Public Key do Mercado Pago no config.php antes de ativar o cartão.';
      }
      return null;
    }

    // Indica se o meio escolhido é o PIX automático (Mercado Pago).
    isAutomatico() {
      return this.formRecebimento.tipo === this.pagamentoService.TIPO_PIX_AUTOMATICO;
    }

    // Cartão (E25): sem conta bancária, com parcelas e valor mínimo da parcela.
    isCartao() {
      return this.formRecebimento.tipo === this.pagamentoService.TIPO_CARTAO;
    }

    // Indica se o meio escolhido usa o Mercado Pago (PIX automático ou cartão).
    isMercadoPago() {
      return this.isAutomatico() || this.isCartao();
    }

    // Valida e envia a conta ao container; o modal fecha só no sucesso.
    enviarConta() {
      this.enviar(this.validarConta(), () => this.onSalvarConta({ conta: angular.copy(this.formConta) }), () => {
        this.modalConta = false;
      });
    }

    // Valida e envia o meio ao container; o modal fecha só no sucesso.
    enviarRecebimento() {
      const form = Object.assign({}, this.formRecebimento, { ordem: this.formRecebimento.ordem === null ? 0 : this.formRecebimento.ordem });
      this.formRecebimento = form;
      this.enviar(this.validarRecebimento(), () => this.onSalvarRecebimento({ recebimento: angular.copy(form) }), () => {
        this.modalRecebimento = false;
      });
    }

    // Em erro o container avisa pelo toast e o modal continua aberto.
    enviar(erro, salvar, fechar) {
      if (this.salvando) {
        return;
      }
      if (erro) {
        this.onAviso({ tipo: 'erro', texto: erro });
        return;
      }
      this.salvando = true;
      this.$q.when(salvar())
        .then(fechar)
        .catch(angular.noop)
        .finally(() => {
          this.salvando = false;
        });
    }

  }

  angular
    .module('luci.secao-pagamentos')
    .controller('SecaoPagamentosController', SecaoPagamentosController);
})();
