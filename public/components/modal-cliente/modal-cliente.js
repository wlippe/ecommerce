(() => {
  'use strict';

  // <app-modal-cliente aberto cliente carregando reenviando on-fechar on-reenviar on-abrir-pedido="fn(id)">: a conta de um cliente (nome,
  // e-mail, telefone, confirmação, cadastro, endereços) e os pedidos dele; o olho de cada pedido emite onAbrirPedido. "Reenviar
  // confirmação" só aparece com o e-mail não confirmado. Só leitura.
  angular
    .module('luci.modal-cliente', ['luci.core', 'luci.modal', 'luci.status'])
    .component('appModalCliente', {
      templateUrl: '/public/components/modal-cliente/modal-cliente.html',
      bindings: {
        aberto: '<',
        cliente: '<',
        carregando: '<',
        reenviando: '<',
        onFechar: '&',
        onReenviar: '&',
        onAbrirPedido: '&'
      },
      controller: 'ModalClienteController'
    });

  class ModalClienteController {

    // Dependências injetadas pelo Angular.
    static get $inject() {
      return ['PedidoService'];
    }

    // Guarda o serviço e inicia os dados exibidos.
    constructor(PedidoService) {
      this.pedidoService = PedidoService;
      this.cadastro = '';
      this.confirmadoEm = '';
      this.telefone = '';
      this.pedidos = [];
    }

    // Formata datas, telefone e pedidos do cliente aberto.
    $onChanges() {
      const cliente = this.cliente || null;
      this.cadastro = cliente ? this.pedidoService.formatarData(cliente.criadoEm, true) : '';
      this.confirmadoEm = cliente ? this.pedidoService.formatarData(cliente.verificadoEm, true) : '';
      this.telefone = cliente ? this.formatarTelefone(cliente.telefone) : '';
      this.pedidos = cliente && cliente.pedidos ? cliente.pedidos.map((p) => Object.assign({}, p, {
        data: this.pedidoService.formatarData(p.criadoEm, true),
        classe: this.pedidoService.classeSituacao(p.situacao),
        classePagamento: this.pedidoService.classePagamento(p.pagamentoSituacao)
      })) : [];
    }

    // Telefone da conta: só DDD e número (10 ou 11 dígitos); fora disso aparece como está.
    formatarTelefone(digitos) {
      const numeros = String(digitos || '');
      if (!numeros) {
        return '—';
      }
      if (numeros.length === 10 || numeros.length === 11) {
        const miolo = numeros.length === 11 ? 7 : 6;
        return '(' + numeros.slice(0, 2) + ') ' + numeros.slice(2, miolo) + '-' + numeros.slice(miolo);
      }
      return numeros;
    }

  }

  angular
    .module('luci.modal-cliente')
    .controller('ModalClienteController', ModalClienteController);
})();
