(() => {
  'use strict';

  // <app-secao-conta usuario="..." on-salvar-nome="fn(nome)" on-salvar-senha="fn(senhas)">: nome e senha do usuário logado.
  // Os eventos devolvem a promessa da gravação; o formulário só é limpo quando ela dá certo.
  angular
    .module('luci.secao-conta', [])
    .component('appSecaoConta', {
      templateUrl: '/public/components/secao-conta/secao-conta.html',
      bindings: {
        usuario: '<',
        onSalvarNome: '&',
        onSalvarSenha: '&'
      },
      controller: 'SecaoContaController'
    });

  class SecaoContaController {

    static get $inject() {
      return ['$q'];
    }

    constructor($q) {
      this.$q = $q;
      this.nome = '';
      this.salvandoNome = false;
      this.salvandoSenha = false;
      this.limparSenhas();
    }

    $onChanges(mudancas) {
      if (mudancas.usuario) {
        this.nome = (this.usuario && this.usuario.nome) || '';
      }
    }

    limparSenhas() {
      this.senhas = { atual: '', nova: '', confirmacao: '' };
      this.mostrar = { atual: false, nova: false, confirmacao: false };
    }

    alternar(campo) {
      this.mostrar = Object.assign({}, this.mostrar, { [campo]: !this.mostrar[campo] });
    }

    isNomeAlterado() {
      const nome = this.nome.trim();
      return !!nome && !!this.usuario && nome !== this.usuario.nome;
    }

    isSenhasIguais() {
      return !!this.senhas.nova && this.senhas.nova === this.senhas.confirmacao;
    }

    salvarNome() {
      if (!this.isNomeAlterado() || this.salvandoNome) {
        return;
      }
      this.salvandoNome = true;
      this.$q.when(this.onSalvarNome({ nome: this.nome.trim() }))
        .catch(angular.noop)
        .finally(() => {
          this.salvandoNome = false;
        });
    }

    salvarSenha() {
      if (!this.senhas.atual || !this.isSenhasIguais() || this.salvandoSenha) {
        return;
      }
      this.salvandoSenha = true;
      this.$q.when(this.onSalvarSenha({ senhas: Object.assign({}, this.senhas) }))
        .then(() => this.limparSenhas())
        .catch(angular.noop)
        .finally(() => {
          this.salvandoSenha = false;
        });
    }

  }

  angular
    .module('luci.secao-conta')
    .controller('SecaoContaController', SecaoContaController);
})();
