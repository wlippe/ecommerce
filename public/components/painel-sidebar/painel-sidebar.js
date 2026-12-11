(() => {
  'use strict';

  // <app-painel-sidebar secao aberto usuario iniciais on-ir="fn(secao)" on-conta on-sair>: menu lateral do painel, agrupado; mostra só os itens das áreas do papel do usuário.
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

    // Dependências injetadas no controller.
    static get $inject() {
      return ['LOJA'];
    }

    // Define os grupos e itens do menu; a visibilidade vem do papel do usuário.
    constructor(LOJA) {
      this.loja = LOJA;
      this.grupos = [
        { id: 'principal', rotulo: 'Principal', itens: [
          { id: 'dashboard', rotulo: 'Visão geral', icone: 'bi-house-door' }
        ] },
        { id: 'vendas', rotulo: 'Vendas', itens: [
          { id: 'pedidos', rotulo: 'Pedidos', icone: 'bi-receipt' },
          { id: 'clientes', funcionalidade: 'clientes', rotulo: 'Clientes', icone: 'bi-people' },
          { id: 'atendimento', funcionalidade: 'atendimento', rotulo: 'Atendimento', icone: 'bi-headset' },
          { id: 'duvidas', funcionalidade: 'duvidas', rotulo: 'Dúvidas', icone: 'bi-patch-question', area: 'atendimento' },
          { id: 'cupons', funcionalidade: 'cupons', rotulo: 'Cupons', icone: 'bi-ticket-perforated' },
          { id: 'promocoes', funcionalidade: 'promocoes', rotulo: 'Promoções', icone: 'bi-stars' },
          { id: 'newsletter', funcionalidade: 'newsletter', rotulo: 'Newsletter', icone: 'bi-envelope-paper' },
          { id: 'campanhas', funcionalidade: 'campanhas', rotulo: 'Campanhas', icone: 'bi-megaphone' },
          { id: 'emails', rotulo: 'E-mails', icone: 'bi-envelope' }
        ] },
        { id: 'gestao', rotulo: 'Gestão', itens: [
          { id: 'relatorios', funcionalidade: 'relatorios', rotulo: 'Relatórios', icone: 'bi-bar-chart-line' }
        ] },
        { id: 'catalogo', rotulo: 'Catálogo', itens: [
          { id: 'produtos', rotulo: 'Cadastro de produtos', icone: 'bi-box-seam' },
          { id: 'estoque', rotulo: 'Controle de estoque', icone: 'bi-boxes' },
          { id: 'atributos', rotulo: 'Opções de produto', icone: 'bi-palette2' },
          { id: 'avaliacoes', funcionalidade: 'avaliacoes', rotulo: 'Avaliações', icone: 'bi-star' }
        ] },
        { id: 'loja', rotulo: 'Loja', itens: [
          { id: 'visual', rotulo: 'Personalizar site', icone: 'bi-brush' },
          { id: 'home', funcionalidade: 'home', area: 'visual', rotulo: 'Home da loja', icone: 'bi-house' },
          { id: 'transportadoras', rotulo: 'Transportadoras', icone: 'bi-truck' },
          { id: 'pagamentos', rotulo: 'Pagamentos', icone: 'bi-cash-coin' },
          { id: 'paginas', funcionalidade: 'paginas', rotulo: 'Páginas', icone: 'bi-file-earmark-text' },
          { id: 'perguntas', funcionalidade: 'perguntas', area: 'paginas', rotulo: 'Perguntas', icone: 'bi-question-circle' },
          { id: 'funcionalidades', rotulo: 'Funcionalidades', icone: 'bi-toggles' }
        ] },
        { id: 'seguranca', rotulo: 'Segurança', itens: [
          { id: 'usuarios', rotulo: 'Usuários', icone: 'bi-person-gear' },
          { id: 'auditoria', rotulo: 'Auditoria', icone: 'bi-shield-check' },
          { id: 'incidentes', funcionalidade: 'incidentes', rotulo: 'Incidentes', icone: 'bi-exclamation-octagon' }
        ] }
      ];
      this.gruposVisiveis = [];
    }

    // Só exibição: o menu mostra as áreas do papel (usuario.areas); o servidor recusa o resto em toda rota. Sem usuário carregado, só a Visão geral.
    // F03: o item com `funcionalidade: '<chave>'` some se a chave não está em usuario.funcionalidades (a lista só vem com o usuário carregado do painel).
    $onChanges(mudancas) {
      if (mudancas.usuario) {
        const areas = (this.usuario && this.usuario.areas) || ['dashboard'];
        const ligadas = this.usuario && this.usuario.funcionalidades;
        this.gruposVisiveis = this.grupos
          .map((grupo) => Object.assign({}, grupo, { itens: grupo.itens.filter((item) => areas.indexOf(item.area || item.id) >= 0 && (!item.funcionalidade || !ligadas || ligadas.indexOf(item.funcionalidade) >= 0)) }))
          .filter((grupo) => grupo.itens.length > 0);
      }
    }

  }

  angular
    .module('luci.painel-sidebar')
    .controller('PainelSidebarController', PainelSidebarController);
})();
