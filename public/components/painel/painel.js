// <app-painel>: view principal do dashboard. Guarda o estado (seção atual, menu, modais, tamanhos e cores)
// e monta os demais componentes, que só recebem dados e avisam eventos.
//
// A seção atual vem do endereço (dashboard.html#!/produtos), então o botão voltar do navegador
// e links diretos para uma seção funcionam.
(function () {
  'use strict';

  var SECOES = {
    dashboard: 'Visão geral',
    produtos: 'Cadastro de produtos',
    estoque: 'Controle de estoque',
    atributos: 'Tamanhos e cores'
  };

  angular
    .module('luci.painel-view', ['luci.core'])
    .component('appPainel', {
      templateUrl: '/public/components/painel/painel.html',
      controller: PainelController
    });

  PainelController.$inject = ['$scope', '$location', '$window', '$timeout', 'AdminService'];
  function PainelController($scope, $location, $window, $timeout, AdminService) {
    var ctrl = this;

    // --- Dados (de exemplo) ------------------------------------------------
    ctrl.produtos = AdminService.produtos();
    ctrl.produtosRecentes = ctrl.produtos;
    ctrl.variacoes = AdminService.variacoes();
    ctrl.resumo = AdminService.resumo();
    ctrl.resumoEstoque = AdminService.resumoEstoque();
    ctrl.alertas = AdminService.alertas();

    // Tamanhos e cores são sempre substituídos por listas novas (nunca alterados no lugar),
    // assim todos os componentes filhos percebem a mudança.
    ctrl.tamanhos = AdminService.tamanhos();
    ctrl.cores = AdminService.cores();

    // --- Seção atual -------------------------------------------------------
    ctrl.secao = 'dashboard';
    ctrl.titulo = SECOES.dashboard;
    ctrl.menuAberto = false;

    function lerSecao() {
      var id = ($location.path() || '').replace('/', '');
      ctrl.secao = SECOES[id] ? id : 'dashboard';
      ctrl.titulo = SECOES[ctrl.secao];
    }

    ctrl.$onInit = lerSecao;
    $scope.$on('$locationChangeSuccess', lerSecao);   // botão voltar/avançar e links diretos

    ctrl.ir = function (id) {
      if (!SECOES[id]) { id = 'dashboard'; }
      ctrl.menuAberto = false;
      $location.path('/' + id);
      lerSecao();
      $window.scrollTo({ top: 0, behavior: 'smooth' });
    };

    ctrl.alternarMenu = function () {
      ctrl.menuAberto = !ctrl.menuAberto;
    };

    // --- Modais ------------------------------------------------------------
    ctrl.modais = { produto: false, estoque: false, atributos: false };

    ctrl.abrirModal = function (nome) { ctrl.modais[nome] = true; };
    ctrl.fecharModal = function (nome) { ctrl.modais[nome] = false; };

    // Do formulário de produto para o gerenciador de opções (espera o primeiro fechar).
    ctrl.gerenciarOpcoes = function () {
      ctrl.modais.produto = false;
      $timeout(function () { ctrl.modais.atributos = true; }, 250);
    };

    // --- Avisos ------------------------------------------------------------
    ctrl.notificacao = null;
    function avisar(texto) { ctrl.notificacao = { texto: texto }; }

    ctrl.salvarProduto = function (produto) {
      ctrl.modais.produto = false;
      avisar('Formulário demonstrativo: ' + produto.imagens.length + ' imagem(ns) selecionada(s). Conecte ao backend para salvar.');
    };

    ctrl.registrarMovimentacao = function () {
      ctrl.modais.estoque = false;
      avisar('Movimentação demonstrativa. Nenhuma quantidade foi alterada.');
    };

    // --- Tamanhos e cores --------------------------------------------------
    ctrl.adicionarTamanho = function (nome) { ctrl.tamanhos = AdminService.adicionarTamanho(ctrl.tamanhos, nome); };
    ctrl.removerTamanho = function (indice) { ctrl.tamanhos = AdminService.removerItem(ctrl.tamanhos, indice); };
    ctrl.adicionarCor = function (nome, hex) { ctrl.cores = AdminService.adicionarCor(ctrl.cores, nome, hex); };
    ctrl.removerCor = function (indice) { ctrl.cores = AdminService.removerItem(ctrl.cores, indice); };
  }
})();
