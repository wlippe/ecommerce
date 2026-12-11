(() => {
  'use strict';

  // <app-secao-incidentes ativa="secao === 'incidentes'" on-aviso="fn(texto, tipo)">: seção com estado e carga próprios (convenção das
  // seções novas do painel). Incidentes de segurança (LGPD): lista paginada, buscada e ordenada no servidor; recarrega ao abrir a
  // seção. "Adicionar" e o lápis abrem o <app-modal-incidente>; não há exclusão (o registro é histórico).
  const COLUNAS = [
    { campo: 'ocorridoEm', rotulo: 'Ocorrido em' },
    { campo: 'descricao', rotulo: 'Descrição' },
    { campo: 'anpdEm', rotulo: 'ANPD' },
    { campo: 'titularesEm', rotulo: 'Titulares' },
    { campo: 'autor', rotulo: 'Registrado por' }
  ];

  const ATRASO_BUSCA = 400;

  angular
    .module('luci.secao-incidentes', ['luci.core', 'luci.modal-incidente'])
    .component('appSecaoIncidentes', {
      templateUrl: '/public/components/secao-incidentes/secao-incidentes.html',
      bindings: {
        ativa: '<',
        onAviso: '&'
      },
      controller: 'SecaoIncidentesController'
    });

  class SecaoIncidentesController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['ApiService', 'IncidenteService', 'EstoqueService', 'PAINEL_CONFIG'];
    }

    // Guarda as dependências e inicia o estado da tela.
    constructor(ApiService, IncidenteService, EstoqueService, PAINEL_CONFIG) {
      this.api = ApiService;
      this.incidenteService = IncidenteService;
      this.estoqueService = EstoqueService;
      this.porPagina = PAINEL_CONFIG.porPagina;
      this.colunas = COLUNAS;
      this.atrasoBusca = ATRASO_BUSCA;
      this.filtro = { termo: '' };
      this.ordem = null;
      this.pagina = 1;
      this.totalPaginas = 1;
      this.linhas = [];
      this.carregando = false;
      this.requisicao = 0;
      this.modalAberto = false;
      this.incidenteAberto = null;
      this.salvando = false;
    }

    // Recarrega a lista ao abrir a seção.
    $onChanges(mudancas) {
      if (mudancas.ativa && this.ativa) {
        this.carregar();
      }
    }

    // Aplica a busca da tabela e volta para a página 1.
    filtrar(filtro) {
      this.filtro = filtro;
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

    // Só a última consulta vale: a resposta de uma consulta antiga que chega depois é descartada. Se a página pedida passou
    // do fim, pede a última.
    carregar() {
      const numero = ++this.requisicao;
      this.carregando = true;
      return this.incidenteService.listarPagina({
        pagina: this.pagina,
        por_pagina: this.porPagina,
        busca: this.filtro.termo,
        ordem: this.ordem ? this.ordem.campo : null,
        direcao: this.ordem ? (this.ordem.crescente ? 'asc' : 'desc') : null
      }).then((resultado) => {
        if (numero !== this.requisicao) {
          return null;
        }
        const totalPaginas = Math.max(1, Math.ceil(resultado.meta.total / (resultado.meta.porPagina || this.porPagina)));
        if (this.pagina > totalPaginas) {
          this.pagina = totalPaginas;
          return this.carregar();
        }
        this.linhas = resultado.itens.map((i) => Object.assign({}, i, {
          ocorrido: this.incidenteService.formatarData(i.ocorridoEm),
          anpd: this.incidenteService.formatarData(i.anpdEm),
          titulares: this.incidenteService.formatarData(i.titularesEm)
        }));
        this.totalPaginas = totalPaginas;
        this.carregando = false;
        return null;
      }).catch((resposta) => {
        if (numero !== this.requisicao) {
          return;
        }
        this.carregando = false;
        if (!resposta || resposta.status !== 401) {
          this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
        }
      });
    }

    // Abre o modal vazio para cadastrar um registro novo.
    novo() {
      this.incidenteAberto = null;
      this.modalAberto = true;
    }

    // Edita o próprio registro da linha (o modal recebe uma cópia nova a cada abertura).
    editar(incidente) {
      this.incidenteAberto = Object.assign({}, incidente);
      this.modalAberto = true;
    }

    // Fecha o modal do incidente.
    fechar() {
      this.modalAberto = false;
    }

    // Em erro o toast avisa e o modal continua aberto.
    salvar(incidente) {
      if (this.salvando) {
        return;
      }
      this.salvando = true;
      this.incidenteService.salvar(incidente)
        .then(() => {
          this.modalAberto = false;
          this.onAviso({ texto: 'Incidente salvo.', tipo: 'sucesso' });
          return this.carregar();
        })
        .catch((resposta) => {
          if (!resposta || resposta.status !== 401) {
            this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
          }
        })
        .finally(() => {
          this.salvando = false;
        });
    }

  }

  angular
    .module('luci.secao-incidentes')
    .controller('SecaoIncidentesController', SecaoIncidentesController);
})();
