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

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$q'];
    }

    // Guarda o $q e deixa o nome, as senhas e as duas etapas no estado inicial.
    constructor($q) {
      this.$q = $q;
      this.nome = '';
      this.salvandoNome = false;
      this.salvandoSenha = false;
      this.limparSenhas();
      this.limparDuasEtapas();
    }

    // Copia o nome do usuário para o campo quando o usuário chega ou muda.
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

    // Esvazia os campos de senha e esconde o texto digitado.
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

    // Mostra ou esconde o texto de um campo de senha.
    alternar(campo) {
      this.mostrar = Object.assign({}, this.mostrar, { [campo]: !this.mostrar[campo] });
    }

    // O nome digitado é novo e não está vazio.
    isNomeAlterado() {
      const nome = this.nome.trim();
      return !!nome && !!this.usuario && nome !== this.usuario.nome;
    }

    // A nova senha foi digitada e é igual à confirmação.
    isSenhasIguais() {
      return !!this.senhas.nova && this.senhas.nova === this.senhas.confirmacao;
    }

    // O código tem pelo menos 6 caracteres, sem contar espaços.
    isCodigoPreenchido() {
      return this.duasEtapas.codigo.replace(/\s+/g, '').length >= 6;
    }

    // Envia o novo nome ao container; só libera o botão de novo quando a promessa termina.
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

    // Envia a senha atual e a nova ao container; limpa os campos só no sucesso.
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

    // Pede o segredo das duas etapas e mostra o QR Code para o usuário ativar.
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

    // Abre uma etapa das duas etapas (gerar ou desativar) com os campos limpos.
    abrir(etapa) {
      this.duasEtapas = { codigo: '', senha: '' };
      this.etapa = etapa;
    }

    // Cancela o que está em andamento nas duas etapas e volta ao resumo.
    cancelar() {
      this.limparDuasEtapas();
    }

    // Confirma a ativação das duas etapas com o código do aplicativo.
    ativar() {
      this.enviarCodigo(() => this.onAtivarDuasEtapas({ codigo: this.duasEtapas.codigo }));
    }

    // Gera novos códigos de recuperação com o código do aplicativo.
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

    // Desativa as duas etapas com a senha atual e o código (do aplicativo ou de recuperação).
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

    // Pede ao container para copiar os códigos de recuperação, um por linha.
    copiarCodigos() {
      this.onCopiar({ texto: this.codigos.join('\n') });
    }

  }

  angular
    .module('luci.secao-conta')
    .controller('SecaoContaController', SecaoContaController);
})();
