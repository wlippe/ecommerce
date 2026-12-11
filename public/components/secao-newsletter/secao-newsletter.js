(() => {
  'use strict';

  // <app-secao-newsletter ativa="secao === 'newsletter'" on-aviso="fn(texto, tipo)" on-confirmar="fn(confirmacao)">: inscritos da newsletter
  // (E55; funcionalidade isolada, só o Dono). Seção com estado e carga próprios: cartões de resumo (confirmados, pendentes, descadastrados),
  // lista paginada, buscada (e-mail), filtrada por situação e ordenada no servidor; recarrega ao abrir. "Exportar CSV" baixa com os
  // filtros atuais. O botão de descadastrar (confirmação no <app-modal-confirm> do container) serve quando o titular pede o
  // cancelamento por outro canal. Sem Adicionar nem Excluir: a inscrição é só do titular. O toast é do container.
  const COLUNAS = [
    { campo: 'email', rotulo: 'E-mail' },
    { campo: 'situacao', rotulo: 'Situação' },
    { campo: 'origem', rotulo: 'Origem' },
    { campo: 'consentidoEm', rotulo: 'Consentimento' },
    { campo: 'confirmadoEm', rotulo: 'Confirmação' }
  ];

  const FILTROS = [
    { valor: '', rotulo: 'Todas as situações' },
    { valor: '2', rotulo: 'Confirmadas' },
    { valor: '1', rotulo: 'Pendentes' },
    { valor: '3', rotulo: 'Descadastradas' }
  ];

  const CLASSES = { 1: 'low', 2: 'ok', 3: 'out' };

  // Igual ao LIMITE_CSV do servidor: acima disso a exportação é recusada, então a tela já pede para filtrar.
  const LIMITE_CSV = 50000;
  const ATRASO_BUSCA = 400;

  angular
    .module('luci.secao-newsletter', ['luci.core'])
    .component('appSecaoNewsletter', {
      templateUrl: '/public/components/secao-newsletter/secao-newsletter.html',
      bindings: {
        ativa: '<',
        onAviso: '&',
        onConfirmar: '&'
      },
      controller: 'SecaoNewsletterController'
    });

  class SecaoNewsletterController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$q', '$window', 'ApiService', 'ClienteService', 'EstoqueService', 'PedidoService', 'PAINEL_CONFIG'];
    }

    // Guarda as dependências e inicia o estado da tela.
    constructor($q, $window, ApiService, ClienteService, EstoqueService, PedidoService, PAINEL_CONFIG) {
      this.$q = $q;
      this.$window = $window;
      this.api = ApiService;
      this.clienteService = ClienteService;
      this.estoqueService = EstoqueService;
      this.pedidoService = PedidoService;
      this.porPagina = PAINEL_CONFIG.porPagina;
      this.colunas = COLUNAS;
      this.filtros = FILTROS;
      this.atrasoBusca = ATRASO_BUSCA;
      this.situacao = '';
      this.filtro = { termo: '' };
      this.ordem = null;
      this.pagina = 1;
      this.totalPaginas = 1;
      this.total = 0;
      this.linhas = [];
      this.resumo = { confirmados: 0, pendentes: 0, descadastrados: 0 };
      this.carregando = false;
      this.requisicao = 0;
    }

    // Recarrega a lista ao abrir a seção.
    $onChanges(mudancas) {
      if (mudancas.ativa && this.ativa) {
        this.carregarResumo();
        this.carregar();
      }
    }

    // Aplica a busca da tabela e volta para a página 1.
    filtrar(filtro) {
      this.filtro = filtro;
      this.pagina = 1;
      this.carregar();
    }

    // Aplica a mudança de um filtro e volta para a página 1.
    mudarFiltro() {
      this.pagina = 1;
      this.carregar();
    }

    // Alterna a ordem da coluna (crescente ou decrescente) e volta para a página 1.
    ordenarPor(campo) {
      this.ordem = this.estoqueService.alternarOrdem(this.ordem, campo);
      this.pagina = 1;
      this.carregar();
    }

    // Vai para a página pedida da lista.
    irParaPagina(pagina) {
      this.pagina = pagina;
      this.carregar();
    }

    // Ícone do cabeçalho conforme a ordem atual da coluna.
    iconeOrdem(campo) {
      return this.estoqueService.iconeOrdem(this.ordem, campo);
    }

    // Valor de aria-sort do cabeçalho conforme a ordem atual da coluna.
    ariaOrdem(campo) {
      return this.estoqueService.ariaOrdem(this.ordem, campo);
    }

    // Filtros e ordem atuais na forma da query string (a lista e o CSV usam os mesmos).
    lerFiltros() {
      return {
        situacao: this.situacao,
        busca: this.filtro.termo,
        ordem: this.ordem ? this.ordem.campo : null,
        direcao: this.ordem ? (this.ordem.crescente ? 'asc' : 'desc') : null
      };
    }

    // Carrega as contagens de confirmados, pendentes e descadastrados dos cartões de resumo.
    carregarResumo() {
      return this.clienteService.resumoNewsletter().then((grupos) => {
        this.resumo = {
          confirmados: grupos[0].quantidade,
          pendentes: grupos[1].quantidade,
          descadastrados: grupos[2].quantidade
        };
      }).catch((resposta) => this.avisarErro(resposta));
    }

    // Só a última consulta vale: a resposta de uma consulta antiga que chega depois é descartada. Se a página pedida passou
    // do fim, pede a última.
    carregar() {
      const numero = ++this.requisicao;
      this.carregando = true;
      const params = Object.assign(this.lerFiltros(), { pagina: this.pagina, por_pagina: this.porPagina });
      return this.clienteService.listarNewsletter(params).then((resultado) => {
        if (numero !== this.requisicao) {
          return null;
        }
        const totalPaginas = Math.max(1, Math.ceil(resultado.meta.total / (resultado.meta.porPagina || this.porPagina)));
        if (this.pagina > totalPaginas) {
          this.pagina = totalPaginas;
          return this.carregar();
        }
        this.linhas = resultado.itens.map((i) => this.montarLinha(i));
        this.totalPaginas = totalPaginas;
        this.total = resultado.meta.total;
        this.carregando = false;
        return null;
      }).catch((resposta) => {
        if (numero !== this.requisicao) {
          return;
        }
        this.carregando = false;
        this.avisarErro(resposta);
      });
    }

    // Linha da lista: a inscrição com a classe da situação e as datas já formatadas.
    montarLinha(inscricao) {
      return Object.assign({}, inscricao, {
        classe: CLASSES[inscricao.situacao] || 'out',
        consentimento: this.pedidoService.formatarData(inscricao.consentidoEm, true),
        confirmacao: this.pedidoService.formatarData(inscricao.confirmadoEm, true)
      });
    }

    // Baixa o CSV com os filtros atuais: o navegador abre o endereço e o servidor responde com o arquivo (a sessão vai pelo cookie).
    // Sem resultado ou acima do limite o toast avisa antes, para o navegador não abrir uma resposta de erro.
    exportar() {
      if (!this.total) {
        this.onAviso({ texto: 'Nenhum inscrito para exportar.', tipo: 'erro' });
        return;
      }
      if (this.total > LIMITE_CSV) {
        this.onAviso({ texto: 'Há mais de 50.000 inscritos neste filtro. Filtre por situação ou busca para exportar.', tipo: 'erro' });
        return;
      }
      this.$window.location.assign(this.clienteService.urlCsvNewsletter(this.lerFiltros()));
    }

    // A confirmação abre no modal do container; no erro o toast avisa e a confirmação continua aberta.
    descadastrar(inscricao) {
      this.onConfirmar({
        confirmacao: {
          titulo: 'Descadastrar inscrito',
          mensagem: 'Descadastrar "' + inscricao.email + '" da newsletter?',
          detalhe: 'Use quando o titular pediu o cancelamento por outro canal. A pessoa deixa de receber os e-mails e só volta se se inscrever de novo.',
          executar: () => this.clienteService.descadastrarNewsletter(inscricao.id)
            .then(() => {
              this.onAviso({ texto: 'Inscrito descadastrado.', tipo: 'sucesso' });
              this.carregarResumo();
              return this.carregar();
            })
            .catch((resposta) => {
              this.avisarErro(resposta);
              return this.$q.reject(resposta);
            })
        }
      });
    }

    // Mostra o erro da API no toast, menos o 401 (a sessão expirada já leva ao login).
    avisarErro(resposta) {
      if (!resposta || resposta.status !== 401) {
        this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
      }
    }

  }

  angular
    .module('luci.secao-newsletter')
    .controller('SecaoNewsletterController', SecaoNewsletterController);
})();
