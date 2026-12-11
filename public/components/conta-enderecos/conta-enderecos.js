(() => {
  'use strict';

  // <app-conta-enderecos on-aviso="fn(texto, tipo)" on-excluir="fn(dados)">: card "Endereços" da /conta. Cuida da própria lista
  // (até 5, um padrão) e do modal de Adicionar/Editar. A exclusão pede a confirmação ao container (on-excluir recebe
  // {titulo, mensagem, detalhe, executar()}); toda mudança recarrega a lista e avisa pelo toast do container.
  const LIMITE = 5;

  angular
    .module('luci.conta-enderecos', ['luci.core', 'luci.status', 'luci.modal-endereco'])
    .component('appContaEnderecos', {
      templateUrl: '/public/components/conta-enderecos/conta-enderecos.html',
      bindings: {
        onAviso: '&',
        onExcluir: '&'
      },
      controller: 'ContaEnderecosController'
    });

  class ContaEnderecosController {

    // Serviços injetados no controller.
    static get $inject() {
      return ['ApiService', 'ClienteService'];
    }

    // Começa carregando, sem endereços.
    constructor(ApiService, ClienteService) {
      this.api = ApiService;
      this.clienteService = ClienteService;
      this.enderecos = [];
      this.carregando = true;
      this.alterando = false;
      this.modalAberto = false;
      this.editando = null;
    }

    // Carrega a lista ao abrir.
    $onInit() {
      this.carregar();
    }

    // Lê os endereços salvos do cliente.
    carregar() {
      return this.clienteService.listarEnderecos()
        .then((enderecos) => {
          this.enderecos = enderecos;
        })
        .catch((resposta) => this.avisar(this.api.mensagemErro(resposta), 'erro'))
        .finally(() => {
          this.carregando = false;
        });
    }

    // Repassa o aviso ao toast do container.
    avisar(texto, tipo) {
      this.onAviso({ texto: texto, tipo: tipo });
    }

    // Endereço em uma linha para exibição.
    resumo(endereco) {
      return this.clienteService.resumoEndereco(endereco);
    }

    // Abre o modal de cadastro, se ainda não chegou ao limite.
    adicionar() {
      if (this.enderecos.length >= LIMITE) {
        this.avisar('Você já tem ' + LIMITE + ' endereços salvos. Exclua um para adicionar outro.', 'erro');
        return;
      }
      this.editando = null;
      this.modalAberto = true;
    }

    // Abre o modal para editar o endereço.
    editar(endereco) {
      this.editando = endereco;
      this.modalAberto = true;
    }

    // Fecha o modal.
    fechar() {
      this.modalAberto = false;
    }

    // Devolve a promessa para o modal mostrar "Salvando…"; no sucesso fecha e recarrega, no erro o toast avisa e o modal continua aberto.
    salvar(endereco) {
      const novo = !endereco.id;
      return this.clienteService.salvarEndereco(endereco)
        .then(() => {
          this.modalAberto = false;
          this.avisar(novo ? 'Endereço adicionado.' : 'Endereço salvo.', 'sucesso');
          return this.carregar();
        })
        .catch((resposta) => {
          this.avisar(this.api.mensagemErro(resposta), 'erro');
          throw resposta;
        });
    }

    // Grava o endereço como padrão e recarrega a lista.
    tornarPadrao(endereco) {
      this.alterando = true;
      this.clienteService.salvarEndereco(Object.assign({}, endereco, { padrao: true }))
        .then(() => {
          this.avisar('Endereço padrão atualizado.', 'sucesso');
          return this.carregar();
        })
        .catch((resposta) => this.avisar(this.api.mensagemErro(resposta), 'erro'))
        .finally(() => {
          this.alterando = false;
        });
    }

    // Pede ao container a confirmação de exclusão do endereço.
    excluir(endereco) {
      this.onExcluir({
        dados: {
          titulo: 'Excluir endereço',
          mensagem: 'Excluir "' + (endereco.apelido || endereco.logradouro) + '"?',
          detalhe: this.resumo(endereco),
          executar: () => this.clienteService.removerEndereco(endereco).then(() => {
            this.avisar('Endereço excluído.', 'sucesso');
            return this.carregar();
          })
        }
      });
    }

  }

  angular
    .module('luci.conta-enderecos')
    .controller('ContaEnderecosController', ContaEnderecosController);
})();
