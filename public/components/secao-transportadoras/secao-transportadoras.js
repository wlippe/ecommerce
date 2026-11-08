(() => {
  'use strict';

  // <app-secao-transportadoras transportadoras="..." on-salvar="fn(transportadora)" on-excluir="fn(transportadora)" on-aviso="fn(tipo, texto)">:
  // tabela das transportadoras (busca, ordenação e paginação) com o modal de Adicionar/Editar. on-salvar devolve a promessa
  // do container; excluir só avisa o container, que pede a confirmação. A retirada na loja só se edita.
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
        transportadoras: '<',
        onSalvar: '&',
        onExcluir: '&',
        onAviso: '&'
      },
      controller: 'SecaoTransportadorasController'
    });

  class SecaoTransportadorasController {

    static get $inject() {
      return ['$q', 'EstoqueService', 'FreteService', 'PAINEL_CONFIG'];
    }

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
      this.form = this.novoForm();
    }

    $onChanges(mudancas) {
      if (mudancas.transportadoras) {
        this.lista = (this.transportadoras || []).map((t) => Object.assign({}, t, {
          tipoTexto: this.freteService.rotuloTipo(t.tipo),
          detalhe: this.detalhe(t)
        }));
        this.aplicar();
      }
    }

    // Linha de apoio abaixo do nome: CEP de origem ou o endereço da retirada.
    detalhe(t) {
      if (t.tipo === TIPO_RETIRADA) {
        return t.descricao || 'Sem endereço cadastrado';
      }
      return t.cep ? 'Origem ' + this.freteService.formatarCep(t.cep) : 'Sem CEP de origem';
    }

    filtrar(filtro) {
      this.filtro = filtro;
      this.pagina = 1;
      this.aplicar();
    }

    ordenarPor(campo) {
      this.ordem = this.estoqueService.alternarOrdem(this.ordem, campo);
      this.pagina = 1;
      this.aplicar();
    }

    irParaPagina(pagina) {
      this.pagina = pagina;
      this.aplicar();
    }

    iconeOrdem(campo) {
      return this.estoqueService.iconeOrdem(this.ordem, campo);
    }

    ariaOrdem(campo) {
      return this.estoqueService.ariaOrdem(this.ordem, campo);
    }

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

    novoForm() {
      return { id: null, tipo: TIPO_MELHOR_ENVIO, nome: '', ativo: false, prazoExtra: 1, cep: null, servicos: '', descricao: '' };
    }

    isRetirada() {
      return this.form.tipo === TIPO_RETIRADA;
    }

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
