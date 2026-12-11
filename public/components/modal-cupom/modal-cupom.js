(() => {
  'use strict';

  // <app-modal-cupom aberto cupom="cupom ou null (novo)" salvando on-fechar on-salvar="fn(cupom)">: cadastra ou edita um cupom (E52).
  // Emite o cupom com o que foi digitado (com o id do registro aberto, na edição); quem abriu grava e fecha.
  const TIPOS = [
    { id: 1, rotulo: 'Percentual (%)' },
    { id: 2, rotulo: 'Valor fixo (R$)' },
    { id: 3, rotulo: 'Frete grátis' }
  ];

  angular
    .module('luci.modal-cupom', ['luci.core', 'luci.modal'])
    .component('appModalCupom', {
      templateUrl: '/public/components/modal-cupom/modal-cupom.html',
      bindings: {
        aberto: '<',
        cupom: '<',
        salvando: '<',
        onFechar: '&',
        onSalvar: '&'
      },
      controller: 'ModalCupomController'
    });

  class ModalCupomController {

    // Começa com o formulário em branco e a lista de tipos de cupom.
    constructor() {
      this.tipos = TIPOS;
      this.form = this.formVazio();
    }

    // Formulário em branco para um cadastro novo.
    formVazio() {
      return {
        codigo: '', tipo: 1, valor: null, minimo: null, inicio: null, fim: null, limiteTotal: null, limiteCliente: null,
        primeiraCompra: false, acumula: false, ativo: true
      };
    }

    // Cada abertura recomeça com uma cópia do cupom (ou em branco, ativo).
    $onChanges(mudancas) {
      if (mudancas.aberto && this.aberto) {
        const c = this.cupom;
        this.form = this.formVazio();
        if (c) {
          this.form = {
            codigo: c.codigo,
            tipo: c.tipo,
            valor: c.tipo === 3 ? null : c.valor,
            minimo: c.minimo > 0 ? c.minimo : null,
            inicio: this.paraData(c.inicio),
            fim: this.paraData(c.fim),
            limiteTotal: c.limiteTotal,
            limiteCliente: c.limiteCliente,
            primeiraCompra: c.primeiraCompra === true,
            acumula: c.acumula === true,
            ativo: c.ativo === true
          };
        }
      }
    }

    // Campos de data (input date) trabalham com Date; o servidor recebe e devolve 'AAAA-MM-DD'.
    paraData(texto) {
      const partes = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(texto || ''));
      return partes ? new Date(+partes[1], +partes[2] - 1, +partes[3]) : null;
    }

    // Converte a data do campo (Date) em texto AAAA-MM-DD para o servidor; null se inválida.
    formatarDia(data) {
      if (!(data instanceof Date) || isNaN(data.getTime())) {
        return null;
      }
      return data.getFullYear() + '-' + String(data.getMonth() + 1).padStart(2, '0') + '-' + String(data.getDate()).padStart(2, '0');
    }

    // Frete grátis não tem valor de desconto.
    isFrete() {
      return Number(this.form.tipo) === 3;
    }

    // Código no formato aceito e valor maior que zero (exceto no frete grátis).
    isValido() {
      return /^[A-Z0-9-]{3,30}$/.test(this.form.codigo || '') && (this.isFrete() || this.form.valor > 0);
    }

    // Emite o cupom digitado, com o id do registro aberto na edição; o servidor valida de novo.
    salvar() {
      if (this.salvando || !this.isValido()) {
        return;
      }
      const f = this.form;
      this.onSalvar({
        cupom: {
          id: this.cupom ? this.cupom.id : null,
          codigo: f.codigo,
          tipo: Number(f.tipo),
          valor: this.isFrete() ? 0 : f.valor,
          minimo: f.minimo || 0,
          inicio: this.formatarDia(f.inicio),
          fim: this.formatarDia(f.fim),
          limite_total: f.limiteTotal || null,
          limite_cliente: f.limiteCliente || null,
          primeira_compra: f.primeiraCompra === true,
          acumula: f.acumula === true,
          ativo: f.ativo === true
        }
      });
    }

  }

  angular
    .module('luci.modal-cupom')
    .controller('ModalCupomController', ModalCupomController);
})();
