// <app-painel-sidebar secao="id" aberto="bool" on-ir="fn(secao)">: menu lateral do painel.
// Em telas pequenas fica escondido e `aberto` o mostra.
(function () {
  'use strict';

  angular
    .module('luci.painel-sidebar', [])
    .component('appPainelSidebar', {
      templateUrl: '/public/components/painel-sidebar/painel-sidebar.html',
      bindings: {
        secao: '<',     // id da seção atual (marca o link ativo)
        aberto: '<',    // menu aberto no celular
        onIr: '&'       // onIr({secao})
      },
      controller: function () {
        this.itens = [
          { id: 'dashboard', rotulo: 'Visão geral', icone: 'bi-house-door' },
          { id: 'produtos', rotulo: 'Cadastro de produtos', icone: 'bi-box-seam' },
          { id: 'estoque', rotulo: 'Controle de estoque', icone: 'bi-boxes' },
          { id: 'atributos', rotulo: 'Tamanhos e cores', icone: 'bi-palette2' }
        ];
      }
    });
})();
