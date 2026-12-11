(() => {
  'use strict';

  // <app-secao-home ativa="secao === 'home'" produtos="lista do painel" on-aviso="fn(texto, tipo)" on-confirmar="fn(confirmacao)">: seção com
  // estado e carga próprios (convenção das seções novas do painel). Seções da home da loja: lista curta (até 20, sem paginação) na ordem da
  // loja; "Adicionar" e o lápis abrem o <app-modal-secao>; as setas trocam a posição com a vizinha; a exclusão passa pelo
  // <app-modal-confirm> do container. produtos são os do painel, para escolher os destaques do tipo manual. O toast é do container.
  angular
    .module('luci.secao-home', ['luci.core', 'luci.modal-secao'])
    .component('appSecaoHome', {
      templateUrl: '/public/components/secao-home/secao-home.html',
      bindings: {
        ativa: '<',
        produtos: '<',
        onAviso: '&',
        onConfirmar: '&'
      },
      controller: 'SecaoHomeController'
    });

  class SecaoHomeController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$q', 'ApiService', 'LojaService'];
    }

    // Guarda as dependências e inicia o estado da tela.
    constructor($q, ApiService, LojaService) {
      this.$q = $q;
      this.api = ApiService;
      this.lojaService = LojaService;
      this.linhas = [];
      this.carregando = false;
      this.movendo = false;
      this.requisicao = 0;
      this.modalAberto = false;
      this.secaoAberta = null;
      this.salvando = false;
    }

    // Recarrega a lista ao abrir a seção.
    $onChanges(mudancas) {
      if (mudancas.ativa && this.ativa) {
        this.carregar();
      }
    }

    // Só a última consulta vale: a resposta de uma consulta antiga que chega depois é descartada.
    carregar() {
      const numero = ++this.requisicao;
      this.carregando = true;
      return this.lojaService.listarSecoes()
        .then((secoes) => {
          if (numero === this.requisicao) {
            this.linhas = secoes;
            this.carregando = false;
          }
        })
        .catch((resposta) => {
          if (numero === this.requisicao) {
            this.carregando = false;
            this.avisarErro(resposta);
          }
        });
    }

    // Abre o modal vazio para cadastrar uma seção nova.
    novo() {
      this.secaoAberta = null;
      this.modalAberto = true;
    }

    // Edita o próprio registro da linha (o modal recebe uma cópia nova a cada abertura).
    editar(secao) {
      this.secaoAberta = Object.assign({}, secao);
      this.modalAberto = true;
    }

    // Fecha o modal da seção.
    fechar() {
      this.modalAberto = false;
    }

    // Em erro o toast avisa e o modal continua aberto.
    salvar(secao) {
      if (this.salvando) {
        return;
      }
      this.salvando = true;
      this.lojaService.salvarSecao(secao)
        .then(() => {
          this.modalAberto = false;
          this.onAviso({ texto: 'Seção salva.', tipo: 'sucesso' });
          return this.carregar();
        })
        .catch((resposta) => this.avisarErro(resposta))
        .finally(() => {
          this.salvando = false;
        });
    }

    // Troca a posição com a vizinha ('subir' ou 'descer') e recarrega a lista de qualquer jeito.
    mover(secao, direcao) {
      if (this.movendo) {
        return;
      }
      this.movendo = true;
      this.lojaService.moverSecao(secao, direcao)
        .catch((resposta) => this.avisarErro(resposta))
        .then(() => this.carregar())
        .finally(() => {
          this.movendo = false;
        });
    }

    // A confirmação abre no modal do container; no erro o toast avisa e a confirmação continua aberta.
    excluir(secao) {
      this.onConfirmar({
        confirmacao: {
          titulo: 'Excluir seção',
          mensagem: 'Excluir a seção "' + secao.titulo + '"?',
          detalhe: 'Ela deixa de aparecer na home da loja. Esta ação não pode ser desfeita.',
          executar: () => this.lojaService.removerSecao(secao)
            .then(() => {
              this.onAviso({ texto: 'Seção excluída.', tipo: 'sucesso' });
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
    .module('luci.secao-home')
    .controller('SecaoHomeController', SecaoHomeController);
})();
