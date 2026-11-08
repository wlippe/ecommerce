(() => {
  'use strict';

  // Situações do pedido (as mesmas de ModelPedido no servidor) e a cor do <app-status> de cada uma.
  const SITUACOES = {
    1: 'low',
    2: 'ok',
    3: 'out',
    4: 'out'
  };
  const SITUACAO_AGUARDANDO = 1;
  const BYTES_UUID = 16;

  // Pedidos do cliente logado: criar (checkout), listar e detalhar (só os próprios), a chave de idempotência da tentativa,
  // datas para exibir e a cópia da chave PIX. Também a lista e o detalhe do painel (todos os pedidos, só administrador).
  class PedidoService {

    static get $inject() {
      return ['$q', '$window', 'ApiService'];
    }

    constructor($q, $window, ApiService) {
      this.$q = $q;
      this.$window = $window;
      this.api = ApiService;
      this.SITUACAO_AGUARDANDO = SITUACAO_AGUARDANDO;
    }

    // dados: {chave, nome, email, telefone, cpf, recebimento, frete, cep, logradouro, numero, complemento, bairro, cidade, uf}.
    criar(dados) {
      return this.api.post('/api/pedidos/criar', dados);
    }

    listar() {
      return this.api.get('/api/pedidos').then((pedidos) => pedidos || []);
    }

    detalhe(id) {
      return this.api.get('/api/pedidos/detalhe?id=' + encodeURIComponent(id));
    }

    // Painel. params: {situacao (1 a 4), de, ate (AAAA-MM-DD), pagina, por_pagina, busca, ordem, direcao}; devolve {itens, meta}.
    listarPainel(params) {
      return this.api.getPagina('/api/pedidos/painel', params);
    }

    // Painel: o pedido completo com a linha do tempo (historico) e os e-mails (notificacoes).
    detalharPainel(id) {
      return this.api.get('/api/pedidos/painel/detalhe?id=' + encodeURIComponent(id));
    }

    // UUID v4 da tentativa de checkout: crypto.randomUUID quando existe (só em HTTPS/localhost), senão getRandomValues.
    gerarChave() {
      const cripto = this.$window.crypto;
      if (cripto && typeof cripto.randomUUID === 'function') {
        return cripto.randomUUID();
      }
      const bytes = new Uint8Array(BYTES_UUID);
      cripto.getRandomValues(bytes);
      bytes[6] = (bytes[6] & 0x0f) | 0x40;
      bytes[8] = (bytes[8] & 0x3f) | 0x80;
      const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
      return hex.slice(0, 8) + '-' + hex.slice(8, 12) + '-' + hex.slice(12, 16) + '-' + hex.slice(16, 20) + '-' + hex.slice(20);
    }

    // O campo com máscara guarda o DDI (55); o pedido recebe só DDD e número (10 ou 11 dígitos).
    telefoneSemDdi(digitos) {
      const numeros = String(digitos || '');
      return numeros.indexOf('55') === 0 && numeros.length >= 12 ? numeros.slice(2) : numeros;
    }

    classeSituacao(situacao) {
      return SITUACOES[situacao] || 'out';
    }

    // "2026-11-08 15:30:00" vira "08/11 15:30" (com ano: "08/11/2026 15:30"); a data vem no fuso da loja.
    formatarData(texto, comAno) {
      const partes = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(String(texto || ''));
      if (!partes) {
        return '';
      }
      const dia = partes[3] + '/' + partes[2] + (comAno ? '/' + partes[1] : '');
      return dia + ' ' + partes[4] + ':' + partes[5];
    }

    // Copia o texto (chave PIX): Clipboard API e, sem ela (HTTP ou navegador antigo), um campo temporário com execCommand.
    copiar(texto) {
      const navegador = this.$window.navigator;
      if (navegador.clipboard && this.$window.isSecureContext) {
        return this.$q.when(navegador.clipboard.writeText(texto)).catch(() => this.copiarComCampo(texto));
      }
      return this.copiarComCampo(texto);
    }

    copiarComCampo(texto) {
      const documento = this.$window.document;
      const campo = documento.createElement('textarea');
      campo.value = texto;
      campo.setAttribute('readonly', '');
      campo.className = 'position-fixed top-0 start-0 opacity-0';
      documento.body.appendChild(campo);
      campo.select();
      let copiou = false;
      try {
        copiou = documento.execCommand('copy');
      } catch (erro) {
        copiou = false;
      }
      documento.body.removeChild(campo);
      return copiou ? this.$q.resolve() : this.$q.reject();
    }

  }

  angular
    .module('luci.core')
    .service('PedidoService', PedidoService);
})();
