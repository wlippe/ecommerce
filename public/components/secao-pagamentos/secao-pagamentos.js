(() => {
  'use strict';

  // <app-secao-pagamentos contas recebimentos on-salvar-conta="fn(conta)" on-excluir-conta="fn(conta)"
  // on-salvar-recebimento="fn(recebimento)" on-excluir-recebimento="fn(recebimento)" on-aviso="fn(tipo, texto)">: seção
  // Pagamentos do painel, com as tabelas de meios de pagamento e de contas bancárias (busca, ordenação e paginação) e os
  // modais de Adicionar/Editar. Salvar devolve a promessa do container; excluir só avisa o container, que pede a confirmação.
  const LIMITE_INSTRUCOES = 500;
  const ORDEM_MAXIMA = 99;

  angular
    .module('luci.secao-pagamentos', ['luci.core', 'luci.modal', 'luci.status'])
    .component('appSecaoPagamentos', {
      templateUrl: '/public/components/secao-pagamentos/secao-pagamentos.html',
      bindings: {
        contas: '<',
        recebimentos: '<',
        onSalvarConta: '&',
        onExcluirConta: '&',
        onSalvarRecebimento: '&',
        onExcluirRecebimento: '&',
        onAviso: '&'
      },
      controller: 'SecaoPagamentosController'
    });

  class SecaoPagamentosController {

    static get $inject() {
      return ['$q', 'EstoqueService', 'PagamentoService', 'PAINEL_CONFIG'];
    }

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

    novaTabela(campoBusca, colunas) {
      return { campoBusca: campoBusca, colunas: colunas, filtro: { termo: '' }, ordem: null, pagina: 1, totalPaginas: 1, lista: [], linhas: [] };
    }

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
          contaTexto: this.textoConta(r.idConta)
        }));
        this.aplicar('recebimentos');
      }
    }

    rotuloConta(conta) {
      return conta.titular + ' · ' + conta.banco;
    }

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

    textoConta(idConta) {
      const conta = (this.contas || []).find((c) => c.id === idConta);
      return conta ? this.rotuloConta(conta) : 'Sem conta';
    }

    filtrar(tabela, filtro) {
      this.tabelas[tabela].filtro = filtro;
      this.tabelas[tabela].pagina = 1;
      this.aplicar(tabela);
    }

    ordenarPor(tabela, campo) {
      this.tabelas[tabela].ordem = this.estoqueService.alternarOrdem(this.tabelas[tabela].ordem, campo);
      this.tabelas[tabela].pagina = 1;
      this.aplicar(tabela);
    }

    irParaPagina(tabela, pagina) {
      this.tabelas[tabela].pagina = pagina;
      this.aplicar(tabela);
    }

    iconeOrdem(tabela, campo) {
      return this.estoqueService.iconeOrdem(this.tabelas[tabela].ordem, campo);
    }

    ariaOrdem(tabela, campo) {
      return this.estoqueService.ariaOrdem(this.tabelas[tabela].ordem, campo);
    }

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

    novoFormConta() {
      return { id: null, titular: '', documento: null, banco: '', agencia: '', numero: '', tipoChave: this.CHAVE_CPF, chave: null, ativo: true };
    }

    novoFormRecebimento() {
      return { id: null, tipo: this.pagamentoService.TIPO_PIX_MANUAL, nome: '', instrucoes: '', ordem: 0, idConta: null, ativo: false };
    }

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

    trocarTipoChave() {
      this.formConta = Object.assign({}, this.formConta, { chave: null });
    }

    fecharConta() {
      this.modalConta = false;
      this.formConta = this.novoFormConta();
    }

    novoRecebimento() {
      this.formRecebimento = this.novoFormRecebimento();
      this.modalRecebimento = true;
    }

    editarRecebimento(recebimento) {
      this.formRecebimento = {
        id: recebimento.id,
        tipo: recebimento.tipo,
        nome: recebimento.nome,
        instrucoes: recebimento.instrucoes || '',
        ordem: recebimento.ordem,
        idConta: recebimento.idConta,
        ativo: !!recebimento.ativo
      };
      this.modalRecebimento = true;
    }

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

    validarRecebimento() {
      const form = this.formRecebimento;
      const conta = (this.contas || []).find((c) => c.id === form.idConta);
      if (!(form.nome || '').trim()) {
        return 'Informe o nome exibido ao cliente.';
      }
      if (!Number.isInteger(form.ordem) || form.ordem < 0 || form.ordem > ORDEM_MAXIMA) {
        return 'Informe a ordem de 0 a ' + ORDEM_MAXIMA + '.';
      }
      if (form.ativo && form.tipo === this.pagamentoService.TIPO_PIX_MANUAL && !(conta && conta.ativo)) {
        return 'Para ativar o PIX, escolha uma conta bancária ativa.';
      }
      return null;
    }

    enviarConta() {
      this.enviar(this.validarConta(), () => this.onSalvarConta({ conta: angular.copy(this.formConta) }), () => {
        this.modalConta = false;
      });
    }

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
