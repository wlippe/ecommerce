// <app-catalogo>: view principal. Guarda o estado (filtros, página, produto aberto)
// e monta os demais componentes, que só recebem dados e avisam eventos.
(function () {
  'use strict';

  angular
    .module('luci.catalogo', ['luci.core'])
    .component('appCatalogo', {
      templateUrl: '/public/components/catalogo/catalogo.html',
      controller: CatalogoController
    });

  CatalogoController.$inject = ['$element', 'ProdutosService', 'CATALOGO_CONFIG'];
  
  function CatalogoController($element, ProdutosService, cfg) {
    var ctrl = this;

    ctrl.tamanhos = cfg.tamanhos;
    ctrl.carregando = true;
    ctrl.produtos = [];
    ctrl.coresDisponiveis = [];

    // `filtros` é sempre substituído por um objeto novo (nunca alterado no lugar),
    // assim os componentes filhos percebem a mudança via bindings '<'.
    ctrl.filtros = { termo: '', cores: [], tamanho: 'TODOS' };

    ctrl.pagina = 1;
    ctrl.totalPaginas = 1;
    ctrl.filtrados = [];
    ctrl.itensPagina = [];
    ctrl.sugestoes = [];
    ctrl.produtoAtivo = null;

    ctrl.$onInit = function () {
      ProdutosService.listar()
        .then(function (lista) {
          ctrl.produtos = lista;
          ctrl.coresDisponiveis = ProdutosService.coresDoCatalogo(lista);
          atualizar();
        })
        .finally(function () {
          ctrl.carregando = false;
        });
    };

    // --- Filtros -----------------------------------------------------------

    function definirFiltros(parcial) {
      ctrl.filtros = angular.extend({}, ctrl.filtros, parcial);
      ctrl.pagina = 1;
      atualizar();
    }

    ctrl.buscar = function (termo) {
      definirFiltros({ termo: termo });
    };

    ctrl.alternarCor = function (nome) {
      var cores = ctrl.filtros.cores;
      definirFiltros({
        cores: cores.indexOf(nome) > -1
          ? cores.filter(function (c) { return c !== nome; })
          : cores.concat(nome)
      });
    };

    ctrl.escolherTamanho = function (tamanho) {
      definirFiltros({ tamanho: tamanho });
    };

    ctrl.limpar = function () {
      definirFiltros({ termo: '', cores: [], tamanho: 'TODOS' });
    };

    // --- Lista e paginação -------------------------------------------------

    function atualizar() {
      ctrl.filtrados = ProdutosService.filtrar(ctrl.produtos, ctrl.filtros);
      ctrl.totalPaginas = Math.max(1, Math.ceil(ctrl.filtrados.length / cfg.porPagina));
      ctrl.pagina = Math.min(ctrl.pagina, ctrl.totalPaginas);

      var inicio = (ctrl.pagina - 1) * cfg.porPagina;
      ctrl.itensPagina = ctrl.filtrados.slice(inicio, inicio + cfg.porPagina);
      ctrl.sugestoes = ctrl.filtrados.length ? [] : ProdutosService.sugestoes(ctrl.produtos, ctrl.filtrados, 3);
    }

    ctrl.irParaPagina = function (numero) {
      ctrl.pagina = numero;
      atualizar();

      var vitrine = $element[0].querySelector('#vitrine');
      if (vitrine) { vitrine.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
    };

    ctrl.textoContagem = function () {
      if (ctrl.carregando) { return 'Carregando…'; }
      var n = ctrl.filtrados.length;
      return n + (n === 1 ? ' produto encontrado' : ' produtos encontrados');
    };

    // --- Modal de detalhes -------------------------------------------------

    ctrl.abrirProduto = function (produto) {
      ctrl.produtoAtivo = produto;
    };

    ctrl.fecharProduto = function () {
      ctrl.produtoAtivo = null;
    };
  }
})();
