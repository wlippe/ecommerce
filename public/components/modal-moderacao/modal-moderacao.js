(() => {
  'use strict';

  // <app-modal-moderacao aberto avaliacao carregando processando on-fechar on-moderar="fn(acao, motivo)" on-responder="fn(resposta)"
  // on-abrir-pedido="fn(id)" on-aviso="fn(texto, tipo)">: uma avaliação para moderar (E54): produto, cliente (nome e e-mail, nunca CPF), nota,
  // comentário e fotos (rota protegida), com Aprovar, Recusar (motivo obrigatório; só o cliente e o painel o veem) e a resposta pública
  // da loja (só depois de aprovada; vazia apaga). Tudo é texto interpolado, nunca HTML. Quem abriu executa e troca a avaliação.
  const LIMITE_MOTIVO = 300;
  const LIMITE_RESPOSTA = 1000;

  angular
    .module('luci.modal-moderacao', ['luci.core', 'luci.modal', 'luci.status'])
    .component('appModalModeracao', {
      templateUrl: '/public/components/modal-moderacao/modal-moderacao.html',
      bindings: {
        aberto: '<',
        avaliacao: '<',
        carregando: '<',
        processando: '<',
        onFechar: '&',
        onModerar: '&',
        onResponder: '&',
        onAbrirPedido: '&',
        onAviso: '&'
      },
      controller: 'ModalModeracaoController'
    });

  class ModalModeracaoController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['PedidoService'];
    }

    // Guarda o serviço e começa com os campos vazios.
    constructor(PedidoService) {
      this.pedidoService = PedidoService;
      this.limiteMotivo = LIMITE_MOTIVO;
      this.limiteResposta = LIMITE_RESPOSTA;
      this.motivo = '';
      this.resposta = '';
      this.moderadoEm = '';
      this.respondidoEm = '';
    }

    // Cada avaliação nova (ou atualizada pelo servidor) recomeça os campos com o que está gravado.
    $onChanges(mudancas) {
      if (mudancas.avaliacao) {
        const avaliacao = this.avaliacao || {};
        this.motivo = avaliacao.motivo || '';
        this.resposta = avaliacao.resposta || '';
        this.moderadoEm = this.pedidoService.formatarData(avaliacao.moderadoEm, true);
        this.respondidoEm = this.pedidoService.formatarData(avaliacao.respondidoEm, true);
      }
    }

    // Pede ao container que aprove a avaliação.
    aprovar() {
      if (!this.processando) {
        this.onModerar({ acao: 'aprovar', motivo: null });
      }
    }

    // Exige o motivo e pede ao container que recuse a avaliação.
    recusar() {
      if (this.processando) {
        return;
      }
      const motivo = String(this.motivo || '').trim();
      if (!motivo) {
        this.onAviso({ texto: 'Informe o motivo da recusa.', tipo: 'aviso' });
        return;
      }
      this.onModerar({ acao: 'recusar', motivo: motivo });
    }

    // Envia a resposta pública da loja; vazia, ela apaga a resposta atual.
    salvarResposta() {
      if (!this.processando) {
        this.onResponder({ resposta: String(this.resposta || '').trim() });
      }
    }

  }

  angular
    .module('luci.modal-moderacao')
    .controller('ModalModeracaoController', ModalModeracaoController);
})();
