(() => {
  'use strict';

  angular
    .module('luci.painel-sidebar', ['luci.core'])
    .component('appPainelSidebar', {
      templateUrl: '/public/components/painel-sidebar/painel-sidebar.html',
      bindings: {
        secao: '<',
        aberto: '<',
        usuario: '<',
        iniciais: '<',
        onIr: '&',
        onConta: '&',
        onSair: '&'
      },
      controller: 'PainelSidebarController'
    });

  class PainelSidebarController {

    static get $inject() {
      return ['LOJA'];
    }

    constructor(LOJA) {
      this.loja = LOJA;
      this.grupos = [
        { id: 'principal', rotulo: 'Principal', itens: [
          { id: 'dashboard', rotulo: 'Visão geral', icone: 'bi-house-door' }
        ] },
        { id: 'vendas', rotulo: 'Vendas', itens: [
          { id: 'pedidos', rotulo: 'Pedidos', icone: 'bi-receipt' },
          { id: 'emails', rotulo: 'E-mails', icone: 'bi-envelope' }
        ] },
        { id: 'catalogo', rotulo: 'Catálogo', itens: [
          { id: 'produtos', rotulo: 'Cadastro de produtos', icone: 'bi-box-seam' },
          { id: 'estoque', rotulo: 'Controle de estoque', icone: 'bi-boxes' },
          { id: 'atributos', rotulo: 'Opções de produto', icone: 'bi-palette2' }
        ] },
        { id: 'loja', rotulo: 'Loja', itens: [
          { id: 'visual', rotulo: 'Personalizar site', icone: 'bi-brush' },
          { id: 'transportadoras', rotulo: 'Transportadoras', icone: 'bi-truck' },
          { id: 'pagamentos', rotulo: 'Pagamentos', icone: 'bi-cash-coin' },
          { id: 'paginas', rotulo: 'Páginas', icone: 'bi-file-earmark-text' }
        ] },
        { id: 'seguranca', rotulo: 'Segurança', itens: [
          { id: 'auditoria', rotulo: 'Auditoria', icone: 'bi-shield-check' }
        ] }
      ];
    }

  }

  angular
    .module('luci.painel-sidebar')
    .controller('PainelSidebarController', PainelSidebarController);
})();
