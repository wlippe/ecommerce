// AdminService: dados de exemplo do painel e regras de estoque/filtro.
// Os tamanhos vêm de CATALOGO_CONFIG, os mesmos usados no catálogo.
(function () {
  'use strict';

  var FOTO = 'https://images.unsplash.com/';
  var LIMITE_ESTOQUE_BAIXO = 5;

  // Dados demonstrativos: substitua por dados retornados pela API PHP.
  var PRODUTOS = [
    { id: 1, name: 'Camiseta Essencial', sku: 'CAM-001', color: 'Off-white', category: 'Básicas', price: 69.90, stock: 24, image: FOTO + 'photo-1521572163474-6864f9cf17ab?auto=format&fit=crop&w=100&q=80' },
    { id: 2, name: 'T-shirt Minimal', sku: 'CAM-002', color: 'Preto', category: 'Minimalistas', price: 79.90, stock: 3, image: FOTO + 'photo-1503341504253-dff4815485f1?auto=format&fit=crop&w=100&q=80' },
    { id: 3, name: 'Camiseta Urban', sku: 'CAM-003', color: 'Cinza', category: 'Estampadas', price: 89.90, stock: 0, image: FOTO + 'photo-1576566588028-4147f3842f27?auto=format&fit=crop&w=100&q=80' },
    { id: 4, name: 'Camiseta Relax', sku: 'CAM-004', color: 'Areia', category: 'Casual', price: 74.90, stock: 18, image: FOTO + 'photo-1562157873-818bc0726f68?auto=format&fit=crop&w=100&q=80' }
  ];

  var VARIACOES = [
    { id: 1, name: 'Camiseta Essencial', sku: 'CAM-001', color: 'Off-white', size: 'P', qty: 8 },
    { id: 2, name: 'Camiseta Essencial', sku: 'CAM-001', color: 'Off-white', size: 'M', qty: 10 },
    { id: 3, name: 'Camiseta Essencial', sku: 'CAM-001', color: 'Off-white', size: 'GG', qty: 3 },
    { id: 4, name: 'T-shirt Minimal', sku: 'CAM-002', color: 'Preto', size: 'G', qty: 2 },
    { id: 5, name: 'Camiseta Urban', sku: 'CAM-003', color: 'Cinza', size: 'M', qty: 0 }
  ];

  var CORES = [
    { name: 'Off-white', hex: '#f2eee5' },
    { name: 'Preto', hex: '#222222' },
    { name: 'Cinza', hex: '#999999' },
    { name: 'Verde', hex: '#687a61' }
  ];

  // Totais de exemplo (numa API real viriam calculados no servidor).
  var RESUMO = { produtos: 48, unidades: 326, baixo: 5, semEstoque: 2 };
  var RESUMO_ESTOQUE = { unidades: 326, variacoesBaixas: 8, variacoesSem: 4, limite: LIMITE_ESTOQUE_BAIXO };
  var ALERTAS = {
    total: 7,
    itens: [
      { tipo: 'danger', nome: 'Camiseta Urban', detalhe: 'CAM-003 · Cinza', quantidade: 0 },
      { tipo: 'warn', nome: 'T-shirt Minimal', detalhe: 'CAM-002 · Preto', quantidade: 3 },
      { tipo: 'warn', nome: 'Camiseta Básica', detalhe: 'CAM-009 · Verde', quantidade: 4 }
    ]
  };

  angular
    .module('luci.core')
    .factory('AdminService', ['CATALOGO_CONFIG', function (cfg) {

      // Situação de uma quantidade: tipo (ok | low | out) e texto exibido.
      function situacao(quantidade) {
        if (quantidade <= 0) { return { tipo: 'out', texto: 'Sem estoque' }; }
        if (quantidade <= LIMITE_ESTOQUE_BAIXO) { return { tipo: 'low', texto: 'Estoque baixo' }; }
        return { tipo: 'ok', texto: 'Disponível' };
      }

      function comSituacao(lista, campo) {
        return lista.map(function (item) {
          return angular.extend({}, item, { situacao: situacao(item[campo]) });
        });
      }

      function normalizar(texto) {
        return String(texto).toLocaleLowerCase('pt-BR');
      }

      // Busca por nome + situação (texto exato, vazio = todas).
      function filtrar(lista, filtro) {
        var termo = normalizar(((filtro && filtro.termo) || '').trim());
        var situacaoTexto = (filtro && filtro.situacao) || '';
        return lista.filter(function (item) {
          return (!termo || normalizar(item.name).indexOf(termo) > -1) &&
            (!situacaoTexto || item.situacao.texto === situacaoTexto);
        });
      }

      function opcoesSituacao(rotuloTodos, rotulos) {
        return [
          { valor: '', rotulo: rotuloTodos },
          { valor: 'Disponível', rotulo: rotulos[0] },
          { valor: 'Estoque baixo', rotulo: rotulos[1] },
          { valor: 'Sem estoque', rotulo: rotulos[2] }
        ];
      }

      // Tamanhos e cores: funções puras que devolvem uma lista nova.
      function adicionarTamanho(lista, nome) {
        var valor = String(nome || '').trim().toUpperCase();
        var existe = lista.some(function (t) { return t.toLowerCase() === valor.toLowerCase(); });
        return (valor && !existe) ? lista.concat(valor) : lista;
      }

      function adicionarCor(lista, nome, hex) {
        var valor = String(nome || '').trim();
        var existe = lista.some(function (c) { return c.name.toLowerCase() === valor.toLowerCase(); });
        return (valor && !existe) ? lista.concat({ name: valor, hex: hex }) : lista;
      }

      function removerItem(lista, indice) {
        return lista.filter(function (_, i) { return i !== indice; });
      }

      return {
        situacao: situacao,
        produtos: function () { return comSituacao(PRODUTOS, 'stock'); },
        variacoes: function () { return comSituacao(VARIACOES, 'qty'); },
        tamanhos: function () { return cfg.tamanhos.slice(); },
        cores: function () { return CORES.map(function (c) { return angular.extend({}, c); }); },
        resumo: function () { return angular.extend({}, RESUMO); },
        resumoEstoque: function () { return angular.extend({}, RESUMO_ESTOQUE); },
        alertas: function () { return ALERTAS; },
        opcoesSituacaoProdutos: function () { return opcoesSituacao('Todos', ['Disponíveis', 'Estoque baixo', 'Sem estoque']); },
        opcoesSituacaoEstoque: function () { return opcoesSituacao('Todas as situações', ['Disponível', 'Estoque baixo', 'Sem estoque']); },
        filtrar: filtrar,
        adicionarTamanho: adicionarTamanho,
        adicionarCor: adicionarCor,
        removerItem: removerItem
      };
    }]);
})();
