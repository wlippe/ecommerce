(() => {
  'use strict';

  // <app-secao-conta aberto usuario on-fechar on-salvar-nome="fn(nome)" on-salvar-senha="fn(senhas)" on-iniciar-duas-etapas
  // on-ativar-duas-etapas="fn(codigo)" on-gerar-codigos="fn(codigo)" on-desativar-duas-etapas="fn(dados)" on-copiar="fn(texto)">:
  // modal "Minha conta" (nome, senha e verificação em duas etapas). Os eventos devolvem a promessa; o formulário só limpa no sucesso.
  angular
    .module('luci.secao-conta', ['luci.modal', 'luci.qr-codigo'])
    .component('appSecaoConta', {
      templateUrl: '/public/components/secao-conta/secao-conta.html',
      bindings: {
        aberto: '<',
        usuario: '<',
        onFechar: '&',
        onSalvarNome: '&',
        onSalvarSenha: '&',
        onIniciarDuasEtapas: '&',
        onAtivarDuasEtapas: '&',
        onGerarCodigos: '&',
        onDesativarDuasEtapas: '&',
        onCopiar: '&'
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
      this.limparDuasEtapas();
    }

    $onChanges(mudancas) {
      if (mudancas.usuario) {
        this.nome = (this.usuario && this.usuario.nome) || '';
      }
    }

    // Ao fechar, descarta o que não foi salvo: senhas digitadas, nome alterado, ativação em andamento e códigos exibidos.
    aoFechar() {
      this.limparSenhas();
      this.limparDuasEtapas();
      this.nome = (this.usuario && this.usuario.nome) || '';
      this.onFechar();
    }

    limparSenhas() {
      this.senhas = { atual: '', nova: '', confirmacao: '' };
      this.mostrar = { atual: false, nova: false, confirmacao: false };
    }

    // etapa: '' (resumo), 'ativar' (QR e código), 'codigos' (códigos de recuperação, uma vez), 'gerar' ou 'desativar'.
    limparDuasEtapas() {
      this.etapa = '';
      this.autenticador = null;
      this.codigos = [];
      this.duasEtapas = { codigo: '', senha: '' };
      this.processando = false;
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

    isCodigoPreenchido() {
      return this.duasEtapas.codigo.replace(/\s+/g, '').length >= 6;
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

    iniciarAtivacao() {
      if (this.processando) {
        return;
      }
      this.processando = true;
      this.$q.when(this.onIniciarDuasEtapas())
        .then((autenticador) => {
          this.autenticador = autenticador;
          this.duasEtapas = { codigo: '', senha: '' };
          this.etapa = 'ativar';
        })
        .catch(angular.noop)
        .finally(() => {
          this.processando = false;
        });
    }

    abrir(etapa) {
      this.duasEtapas = { codigo: '', senha: '' };
      this.etapa = etapa;
    }

    cancelar() {
      this.limparDuasEtapas();
    }

    ativar() {
      this.enviarCodigo(() => this.onAtivarDuasEtapas({ codigo: this.duasEtapas.codigo }));
    }

    gerarCodigos() {
      this.enviarCodigo(() => this.onGerarCodigos({ codigo: this.duasEtapas.codigo }));
    }

    // Ativar e gerar devolvem os códigos de recuperação novos, mostrados só agora.
    enviarCodigo(acao) {
      if (!this.isCodigoPreenchido() || this.processando) {
        return;
      }
      this.processando = true;
      this.$q.when(acao())
        .then((codigos) => {
          this.autenticador = null;
          this.codigos = codigos || [];
          this.duasEtapas = { codigo: '', senha: '' };
          this.etapa = 'codigos';
        })
        .catch(angular.noop)
        .finally(() => {
          this.processando = false;
        });
    }

    desativar() {
      if (!this.duasEtapas.senha || !this.isCodigoPreenchido() || this.processando) {
        return;
      }
      this.processando = true;
      this.$q.when(this.onDesativarDuasEtapas({ dados: { senhaAtual: this.duasEtapas.senha, codigo: this.duasEtapas.codigo } }))
        .then(() => this.limparDuasEtapas())
        .catch(angular.noop)
        .finally(() => {
          this.processando = false;
        });
    }

    copiarCodigos() {
      this.onCopiar({ texto: this.codigos.join('\n') });
    }

  }

  angular
    .module('luci.secao-conta')
    .controller('SecaoContaController', SecaoContaController);
})();
