(() => {
  'use strict';

  // <app-secao-transportadoras ativa="secao === 'transportadoras'" transportadoras="..." on-salvar="fn(transportadora)" on-excluir="fn(transportadora)" on-aviso="fn(tipo, texto)">:
  // tabela das transportadoras (busca, ordenação e paginação) com o modal de Adicionar/Editar. on-salvar devolve a promessa
  // do container; excluir só avisa o container, que pede a confirmação. A retirada na loja só se edita. O card "Melhor Envio" (E28,
  // isolado: estado e carga próprios, recarrega ao abrir a seção) mostra a situação do token e o teste de conexão.
  const TIPO_MELHOR_ENVIO = 1;
  const TIPO_MANUAL = 2;
  const TIPO_RETIRADA = 3;
  const LIMITE_DESCRICAO = 300;
  const PRAZO_EXTRA_MAXIMO = 30;

  const COLUNAS = [
    { campo: 'nome', rotulo: 'Nome', valor: (t) => t.nome },
    { campo: 'tipo', rotulo: 'Tipo', valor: (t) => t.tipoTexto },
    { campo: 'ativo', rotulo: 'Situação', valor: (t) => (t.ativo ? 1 : 0) },
    { campo: 'prazoExtra', rotulo: 'Separação', valor: (t) => t.prazoExtra }
  ];

  angular
    .module('luci.secao-transportadoras', ['luci.core', 'luci.modal', 'luci.status'])
    .component('appSecaoTransportadoras', {
      templateUrl: '/public/components/secao-transportadoras/secao-transportadoras.html',
      bindings: {
        ativa: '<',
        transportadoras: '<',
        onSalvar: '&',
        onExcluir: '&',
        onAviso: '&'
      },
      controller: 'SecaoTransportadorasController'
    });

  class SecaoTransportadorasController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$q', 'EstoqueService', 'FreteService', 'PAINEL_CONFIG'];
    }

    // Guarda os serviços e inicia o estado da tabela e do formulário.
    constructor($q, EstoqueService, FreteService, PAINEL_CONFIG) {
      this.$q = $q;
      this.estoqueService = EstoqueService;
      this.freteService = FreteService;
      this.porPagina = PAINEL_CONFIG.porPagina;
      this.colunas = COLUNAS;
      this.TIPO_MELHOR_ENVIO = TIPO_MELHOR_ENVIO;
      this.TIPO_MANUAL = TIPO_MANUAL;
      this.TIPO_RETIRADA = TIPO_RETIRADA;
      this.limiteDescricao = LIMITE_DESCRICAO;
      this.tiposCadastraveis = [TIPO_MELHOR_ENVIO, TIPO_MANUAL].map((tipo) => ({ tipo: tipo, rotulo: FreteService.rotuloTipo(tipo) }));
      this.filtro = { termo: '' };
      this.ordem = null;
      this.pagina = 1;
      this.totalPaginas = 1;
      this.lista = [];
      this.linhas = [];
      this.modalAberto = false;
      this.salvando = false;
      this.melhorEnvio = null;
      this.testando = false;
      this.form = this.novoForm();
    }

    // Carrega o card do Melhor Envio ao ativar e prepara as linhas quando as transportadoras mudam.
    $onChanges(mudancas) {
      if (mudancas.ativa && this.ativa) {
        this.carregarMelhorEnvio();
      }
      if (mudancas.transportadoras) {
        this.lista = (this.transportadoras || []).map((t) => Object.assign({}, t, {
          tipoTexto: this.freteService.rotuloTipo(t.tipo),
          detalhe: this.detalhe(t)
        }));
        this.aplicar();
      }
    }

    // Lê a situação do token do Melhor Envio; sem a rota o card some.
    carregarMelhorEnvio() {
      return this.freteService.situacaoMelhorEnvio().then((situacao) => {
        this.melhorEnvio = situacao;
      }).catch(() => {
        // F03: com o frete automático desligado a rota responde 404 e o card some
        this.melhorEnvio = null;
      });
    }

    // Data do vencimento (AAAA-MM-DD) em dd/mm/aaaa.
    formatarVencimento(data) {
      return data ? data.split('-').reverse().join('/') : '';
    }

    // Pede uma cotação de teste e mostra o resultado por toast.
    testarMelhorEnvio() {
      if (this.testando) {
        return;
      }
      this.testando = true;
      this.freteService.testarMelhorEnvio()
        .then((resposta) => {
          this.onAviso({ tipo: resposta.resultado === 'ok' ? 'sucesso' : 'erro', texto: resposta.mensagem });
        })
        .catch((resposta) => this.onAviso({ tipo: 'erro', texto: this.freteService.api.mensagemErro(resposta) }))
        .finally(() => {
          this.testando = false;
        });
    }

    // Linha de apoio abaixo do nome: CEP de origem ou o endereço da retirada.
    detalhe(t) {
      if (t.tipo === TIPO_RETIRADA) {
        return t.descricao || 'Sem endereço cadastrado';
      }
      return t.cep ? 'Origem ' + this.freteService.formatarCep(t.cep) : 'Sem CEP de origem';
    }

    // Guarda o termo da busca e volta para a primeira página.
    filtrar(filtro) {
      this.filtro = filtro;
      this.pagina = 1;
      this.aplicar();
    }

    // Alterna a ordenação pela coluna e volta para a primeira página.
    ordenarPor(campo) {
      this.ordem = this.estoqueService.alternarOrdem(this.ordem, campo);
      this.pagina = 1;
      this.aplicar();
    }

    // Vai para a página pedida.
    irParaPagina(pagina) {
      this.pagina = pagina;
      this.aplicar();
    }

    // Ícone do cabeçalho conforme o sentido da ordenação da coluna.
    iconeOrdem(campo) {
      return this.estoqueService.iconeOrdem(this.ordem, campo);
    }

    // Valor de aria-sort do cabeçalho da coluna.
    ariaOrdem(campo) {
      return this.estoqueService.ariaOrdem(this.ordem, campo);
    }

    // Filtra, ordena e pagina a lista de transportadoras.
    aplicar() {
      let lista = this.estoqueService.filtrar(this.lista, this.filtro, 'nome');
      if (this.ordem) {
        const coluna = COLUNAS.find((c) => c.campo === this.ordem.campo);
        lista = this.estoqueService.ordenar(lista, coluna.valor, this.ordem.crescente);
      }
      const resultado = this.estoqueService.paginar(lista, this.pagina, this.porPagina);
      this.linhas = resultado.itens;
      this.pagina = resultado.pagina;
      this.totalPaginas = resultado.totalPaginas;
    }

    // Formulário vazio de transportadora (Melhor Envio, inativa).
    novoForm() {
      return { id: null, tipo: TIPO_MELHOR_ENVIO, nome: '', ativo: false, prazoExtra: 1, cep: null, servicos: '', descricao: '' };
    }

    // Indica se o formulário é de retirada na loja.
    isRetirada() {
      return this.form.tipo === TIPO_RETIRADA;
    }

    // Abre o modal para cadastrar uma transportadora.
    novo() {
      this.form = this.novoForm();
      this.modalAberto = true;
    }

    // O lápis sempre envia o id: a edição altera o próprio registro.
    editar(t) {
      this.form = {
        id: t.id,
        tipo: t.tipo,
        nome: t.nome,
        ativo: !!t.ativo,
        prazoExtra: t.prazoExtra,
        cep: t.cep,
        servicos: t.servicos || '',
        descricao: t.descricao || ''
      };
      this.modalAberto = true;
    }

    // Fecha o modal e zera o formulário.
    fecharModal() {
      this.modalAberto = false;
      this.form = this.novoForm();
    }

    // Confere o básico antes de enviar; o servidor valida tudo de novo.
    validar() {
      const form = this.form;
      if (!(form.nome || '').trim()) {
        return 'Informe o nome da transportadora.';
      }
      if (!Number.isInteger(form.prazoExtra) || form.prazoExtra < 0 || form.prazoExtra > PRAZO_EXTRA_MAXIMO) {
        return 'Informe de 0 a ' + PRAZO_EXTRA_MAXIMO + ' dias de separação.';
      }
      if (form.tipo === TIPO_RETIRADA) {
        return form.ativo && !(form.descricao || '').trim() ? 'Informe o endereço e o horário da retirada.' : null;
      }
      if (form.cep && form.cep.length !== 8) {
        return 'Informe um CEP com 8 números.';
      }
      if (form.tipo === TIPO_MELHOR_ENVIO && form.ativo && !form.cep) {
        return 'Informe o CEP de origem para ativar a cotação.';
      }
      if (!/^[\d,\s]*$/.test(form.servicos || '')) {
        return 'Informe os códigos dos serviços separados por vírgula (ex.: 1,2) ou deixe em branco para todos.';
      }
      return null;
    }

    // Valida e envia a transportadora ao container; o modal fecha só no sucesso.
    enviar() {
      if (this.salvando) {
        return;
      }
      if (this.form.tipo === TIPO_MANUAL) {
        this.form = Object.assign({}, this.form, { ativo: false });
      }
      const erro = this.validar();
      if (erro) {
        this.onAviso({ tipo: 'erro', texto: erro });
        return;
      }
      this.salvando = true;
      this.$q.when(this.onSalvar({ transportadora: angular.copy(this.form) }))
        .then(() => {
          this.modalAberto = false;
        })
        .catch(angular.noop)
        .finally(() => {
          this.salvando = false;
        });
    }

  }

  angular
    .module('luci.secao-transportadoras')
    .controller('SecaoTransportadorasController', SecaoTransportadorasController);
})();
