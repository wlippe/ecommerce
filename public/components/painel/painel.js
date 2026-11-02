(() => {
  'use strict';

  const SECOES = {
    dashboard: 'Visão geral',
    produtos: 'Cadastro de produtos',
    estoque: 'Controle de estoque',
    atributos: 'Tamanhos e cores'
  };

  angular
    .module('luci.painel-view', ['luci.core'])
    .component('appPainel', {
      templateUrl: '/public/components/painel/painel.html',
      controller: 'PainelController'
    });

  class PainelController {

    static get $inject() {
      return ['$scope', '$location', '$window', '$timeout', 'AdminService'];
    }

    constructor($scope, $location, $window, $timeout, AdminService) {
      this.$location = $location;
      this.$window = $window;
      this.$timeout = $timeout;
      this.adminService = AdminService;

      this.produtos = AdminService.produtos();
      this.produtosRecentes = this.produtos;
      this.variacoes = AdminService.variacoes();
      this.resumo = AdminService.resumo();
      this.resumoEstoque = AdminService.resumoEstoque();
      this.alertas = AdminService.alertas();

      this.tamanhos = AdminService.tamanhos();
      this.cores = AdminService.cores();

      this.secao = 'dashboard';
      this.titulo = SECOES.dashboard;
      this.menuAberto = false;
      this.modais = { produto: false, estoque: false, atributos: false };
      this.notificacao = null;

      $scope.$on('$locationChangeSuccess', () => this.lerSecao());
    }

    $onInit() {
      this.lerSecao();
    }

    lerSecao() {
      const id = (this.$location.path() || '').replace('/', '');
      this.secao = SECOES[id] ? id : 'dashboard';
      this.titulo = SECOES[this.secao];
    }

    ir(id) {
      this.menuAberto = false;
      this.$location.path('/' + (SECOES[id] ? id : 'dashboard'));
      this.lerSecao();
      this.$window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    alternarMenu() {
      this.menuAberto = !this.menuAberto;
    }

    abrirModal(nome) {
      this.modais[nome] = true;
    }

    fecharModal(nome) {
      this.modais[nome] = false;
    }

    gerenciarOpcoes() {
      this.modais.produto = false;
      this.$timeout(() => {
        this.modais.atributos = true;
      }, 250);
    }

    avisar(texto) {
      this.notificacao = { texto: texto };
    }

    salvarProduto(produto) {
      this.modais.produto = false;
      this.avisar(`Formulário demonstrativo: ${produto.imagens.length} imagem(ns) selecionada(s). Conecte ao backend para salvar.`);
    }

    registrarMovimentacao() {
      this.modais.estoque = false;
      this.avisar('Movimentação demonstrativa. Nenhuma quantidade foi alterada.');
    }

    adicionarTamanho(nome) {
      this.tamanhos = this.adminService.adicionarTamanho(this.tamanhos, nome);
    }

    removerTamanho(indice) {
      this.tamanhos = this.adminService.removerItem(this.tamanhos, indice);
    }

    adicionarCor(nome, hex) {
      this.cores = this.adminService.adicionarCor(this.cores, nome, hex);
    }

    removerCor(indice) {
      this.cores = this.adminService.removerItem(this.cores, indice);
    }

  }

  angular
    .module('luci.painel-view')
    .controller('PainelController', PainelController);
})();
