(() => {
  'use strict';

  // <app-modal-usuario aberto usuario="administrador ou null (novo)" salvando on-fechar on-salvar="fn(dados)">: cadastra um administrador (nome, e-mail,
  // senha inicial e papel) ou, com o usuário, troca só o papel (nome e e-mail ficam só para leitura). Emite {id?, nome, email, senha, papel}.
  const LIMITE_NOME = 100;
  const LIMITE_EMAIL = 150;
  const TAMANHO_MINIMO_SENHA = 8;
  const PAPEIS = [
    { valor: 1, rotulo: 'Dono', descricao: 'Acesso a tudo, inclusive pagamentos, usuários, auditoria, incidentes, personalizar site, transportadoras e páginas.' },
    { valor: 2, rotulo: 'Operador', descricao: 'Visão geral, pedidos, e-mails, clientes, produtos, estoque e opções de produto.' }
  ];

  angular
    .module('luci.modal-usuario', ['luci.core', 'luci.modal'])
    .component('appModalUsuario', {
      templateUrl: '/public/components/modal-usuario/modal-usuario.html',
      bindings: {
        aberto: '<',
        usuario: '<',
        salvando: '<',
        onFechar: '&',
        onSalvar: '&'
      },
      controller: 'ModalUsuarioController'
    });

  class ModalUsuarioController {

    // Começa com o formulário vazio e a lista de papéis.
    constructor() {
      this.limiteNome = LIMITE_NOME;
      this.limiteEmail = LIMITE_EMAIL;
      this.papeis = PAPEIS;
      this.form = {};
    }

    // Cada abertura recomeça com uma cópia do usuário (ou em branco).
    $onChanges(mudancas) {
      if (mudancas.aberto && this.aberto) {
        const u = this.usuario || {};
        this.form = {
          nome: u.nome || '',
          email: u.email || '',
          senha: '',
          papel: u.papel || null
        };
      }
    }

    // Com usuário aberto só o papel pode mudar.
    isEdicao() {
      return !!this.usuario;
    }

    // Texto de ajuda do papel escolhido.
    descricaoPapel() {
      const papel = PAPEIS.find((p) => p.valor === this.form.papel);
      if (papel) {
        return papel.descricao;
      }
      return '';
    }

    // Papel escolhido e, no cadastro, nome, e-mail e senha com o tamanho mínimo.
    isValido() {
      const f = this.form;
      if (!f.papel) {
        return false;
      }
      if (this.isEdicao()) {
        return true;
      }
      return !!(f.nome || '').trim() && !!(f.email || '').trim() && (f.senha || '').length >= TAMANHO_MINIMO_SENHA;
    }

    // Emite os dados digitados, com o id do usuário aberto na edição.
    salvar() {
      if (this.salvando || !this.isValido()) {
        return;
      }
      const f = this.form;
      this.onSalvar({
        dados: {
          id: this.usuario ? this.usuario.id : null,
          nome: (f.nome || '').trim(),
          email: (f.email || '').trim(),
          senha: f.senha,
          papel: f.papel
        }
      });
    }

  }

  angular
    .module('luci.modal-usuario')
    .controller('ModalUsuarioController', ModalUsuarioController);
})();
