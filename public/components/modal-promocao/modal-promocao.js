(() => {
  'use strict';

  // <app-modal-promocao aberto promocao="promocao ou null (nova)" categorias salvando on-fechar on-salvar="fn(promocao)">: cadastra ou edita
  // uma promoção automática (E53). Emite a promoção com o que foi digitado (com o id do registro aberto, na edição); quem abriu grava e fecha.
  const TIPOS = [
    { id: 1, rotulo: 'Leve N pague M' },
    { id: 2, rotulo: 'Percentual por categoria' },
    { id: 3, rotulo: 'Frete grátis acima de um valor' },
    { id: 4, rotulo: 'Combo de duas categorias' }
  ];

  angular
    .module('luci.modal-promocao', ['luci.core', 'luci.modal'])
    .component('appModalPromocao', {
      templateUrl: '/public/components/modal-promocao/modal-promocao.html',
      bindings: {
        aberto: '<',
        promocao: '<',
        categorias: '<',
        salvando: '<',
        onFechar: '&',
        onSalvar: '&'
      },
      controller: 'ModalPromocaoController'
    });

  class ModalPromocaoController {

    // Começa com o formulário em branco e a lista de tipos de promoção.
    constructor() {
      this.tipos = TIPOS;
      this.form = this.formVazio();
    }

    // Formulário em branco para um cadastro novo.
    formVazio() {
      return {
        nome: '', tipo: 1, idCategoria: null, idCombo: null, compre: null, pague: null, percentual: null, minimo: null,
        inicio: null, fim: null, ordem: 0, ativo: true
      };
    }

    // Cada abertura recomeça com uma cópia da promoção (ou em branco, ativa).
    $onChanges(mudancas) {
      if (mudancas.aberto && this.aberto) {
        const p = this.promocao;
        this.form = this.formVazio();
        if (p) {
          this.form = {
            nome: p.nome,
            tipo: p.tipo,
            idCategoria: p.idCategoria,
            idCombo: p.idCombo,
            compre: p.compre,
            pague: p.pague,
            percentual: p.percentual,
            minimo: p.minimo > 0 ? p.minimo : null,
            inicio: this.paraData(p.inicio),
            fim: this.paraData(p.fim),
            ordem: p.ordem,
            ativo: p.ativo === true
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

    // Tipo da promoção escolhido, como número.
    tipo() {
      return Number(this.form.tipo);
    }

    // Confere os campos exigidos por cada tipo de promoção (o servidor valida de novo).
    isValido() {
      const f = this.form;
      if (!f.nome || !f.nome.trim()) {
        return false;
      }
      if (this.tipo() === 1) {
        return f.compre >= 2 && f.pague >= 1 && f.pague < f.compre;
      }
      if (this.tipo() === 2) {
        return f.percentual > 0 && f.percentual <= 90 && !!f.idCategoria;
      }
      if (this.tipo() === 3) {
        return f.minimo > 0;
      }
      return f.percentual > 0 && f.percentual <= 90 && !!f.idCategoria && !!f.idCombo && f.idCategoria !== f.idCombo;
    }

    // Emite a promoção digitada, com o id do registro aberto na edição.
    salvar() {
      if (this.salvando || !this.isValido()) {
        return;
      }
      const f = this.form;
      this.onSalvar({
        promocao: {
          id: this.promocao ? this.promocao.id : null,
          nome: f.nome.trim(),
          tipo: this.tipo(),
          id_categoria: f.idCategoria || null,
          id_combo: f.idCombo || null,
          compre: f.compre || null,
          pague: f.pague || null,
          percentual: f.percentual || null,
          minimo: f.minimo || 0,
          inicio: this.formatarDia(f.inicio),
          fim: this.formatarDia(f.fim),
          ordem: f.ordem || 0,
          ativo: f.ativo === true
        }
      });
    }

  }

  angular
    .module('luci.modal-promocao')
    .controller('ModalPromocaoController', ModalPromocaoController);
})();
