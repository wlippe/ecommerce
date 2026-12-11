(() => {
  'use strict';

  // <app-modal-endereco aberto endereco="ModelEndereco ou null (novo)" primeiro="true se é o primeiro endereço" on-fechar
  // on-salvar="fn(endereco)" on-aviso="fn(texto, tipo)">: formulário de endereço do cliente (CEP com busca pelo ViaCEP). on-salvar devolve
  // a promessa da gravação: quem abriu fecha o modal no sucesso (no erro ele continua aberto e o container avisa pelo toast).
  const TAMANHO_APELIDO = 30;

  angular
    .module('luci.modal-endereco', ['luci.core', 'luci.modal'])
    .component('appModalEndereco', {
      templateUrl: '/public/components/modal-endereco/modal-endereco.html',
      bindings: {
        aberto: '<',
        endereco: '<',
        primeiro: '<',
        onFechar: '&',
        onSalvar: '&',
        onAviso: '&'
      },
      controller: 'ModalEnderecoController'
    });

  class ModalEnderecoController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$q', 'ApiService', 'FreteService'];
    }

    // Guarda os serviços e as UFs e começa com o formulário vazio.
    constructor($q, ApiService, FreteService) {
      this.$q = $q;
      this.api = ApiService;
      this.freteService = FreteService;
      this.ufs = FreteService.ufs;
      this.tamanhoApelido = TAMANHO_APELIDO;
      this.form = {};
      this.buscando = false;
      this.salvando = false;
    }

    // Cada abertura recomeça com uma cópia do endereço (ou em branco).
    $onChanges(mudancas) {
      if (mudancas.aberto && this.aberto) {
        const e = this.endereco || {};
        this.form = {
          apelido: e.apelido || '',
          cep: e.cep || null,
          logradouro: e.logradouro || '',
          numero: e.numero || '',
          complemento: e.complemento || '',
          bairro: e.bairro || '',
          cidade: e.cidade || '',
          uf: e.uf || '',
          padrao: !!e.padrao || !!this.primeiro
        };
      }
    }

    // O padrão atual só deixa de sê-lo quando outro é marcado; o primeiro endereço sempre é.
    isPadraoFixo() {
      return !!((this.endereco && this.endereco.padrao) || this.primeiro);
    }

    // Preenche rua, bairro, cidade e UF pelo CEP digitado, sem apagar o que já foi escrito se o serviço não trouxer o campo.
    buscarCep() {
      const cep = this.form.cep;
      if (!cep || cep.length !== 8) {
        this.onAviso({ texto: 'Informe um CEP válido, com 8 números.', tipo: 'erro' });
        return;
      }
      this.buscando = true;
      this.freteService.buscarCep(cep)
        .then((achado) => {
          if (this.form.cep !== cep) {
            return;
          }
          this.form.logradouro = achado.logradouro || this.form.logradouro;
          this.form.bairro = achado.bairro || this.form.bairro;
          this.form.cidade = achado.cidade || this.form.cidade;
          this.form.uf = achado.uf || this.form.uf;
        })
        .catch((resposta) => this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' }))
        .finally(() => {
          this.buscando = false;
        });
    }

    // Confere o básico; o servidor valida tudo de novo.
    salvar() {
      if (this.salvando) {
        return;
      }
      const f = this.form;
      if (!f.cep || f.cep.length !== 8) {
        this.onAviso({ texto: 'Informe um CEP válido, com 8 números.', tipo: 'erro' });
        return;
      }
      if (!(f.logradouro || '').trim() || !(f.numero || '').trim() || !(f.bairro || '').trim() || !(f.cidade || '').trim() || !f.uf) {
        this.onAviso({ texto: 'Preencha rua, número, bairro, cidade e UF.', tipo: 'erro' });
        return;
      }
      this.salvando = true;
      this.$q.when(this.onSalvar({
        endereco: {
          id: this.endereco ? this.endereco.id : null,
          apelido: (f.apelido || '').trim() || null,
          cep: f.cep,
          logradouro: f.logradouro,
          numero: f.numero,
          complemento: f.complemento || null,
          bairro: f.bairro,
          cidade: f.cidade,
          uf: f.uf,
          padrao: !!f.padrao
        }
      }))
        .catch(angular.noop)
        .finally(() => {
          this.salvando = false;
        });
    }

  }

  angular
    .module('luci.modal-endereco')
    .controller('ModalEnderecoController', ModalEnderecoController);
})();
