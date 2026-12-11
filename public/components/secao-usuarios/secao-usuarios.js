(() => {
  'use strict';

  // <app-secao-usuarios ativa="secao === 'usuarios'" usuario="usuarioLogado" on-aviso="fn(texto, tipo)" on-confirmar="fn(confirmacao)">: seção com
  // estado e carga próprios (só o Dono). Administradores paginados, buscados e ordenados no servidor; "Adicionar" cadastra, o lápis troca o papel e
  // o botão de situação ativa ou desativa (desativar pede confirmação). Cliente não aparece aqui.
  const COLUNAS = [
    { campo: 'nome', rotulo: 'Nome' },
    { campo: 'email', rotulo: 'E-mail' },
    { campo: 'papel', rotulo: 'Papel' },
    { campo: 'ativo', rotulo: 'Situação' }
  ];

  const ATRASO_BUSCA = 400;

  angular
    .module('luci.secao-usuarios', ['luci.core', 'luci.modal-usuario'])
    .component('appSecaoUsuarios', {
      templateUrl: '/public/components/secao-usuarios/secao-usuarios.html',
      bindings: {
        ativa: '<',
        usuario: '<',
        onAviso: '&',
        onConfirmar: '&'
      },
      controller: 'SecaoUsuariosController'
    });

  class SecaoUsuariosController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$q', 'ApiService', 'PainelService', 'EstoqueService', 'PAINEL_CONFIG'];
    }

    // Guarda os serviços e inicia o estado da lista de administradores.
    constructor($q, ApiService, PainelService, EstoqueService, PAINEL_CONFIG) {
      this.$q = $q;
      this.api = ApiService;
      this.painelService = PainelService;
      this.estoqueService = EstoqueService;
      this.porPagina = PAINEL_CONFIG.porPagina;
      this.colunas = COLUNAS;
      this.atrasoBusca = ATRASO_BUSCA;
      this.filtro = { termo: '' };
      this.ordem = null;
      this.pagina = 1;
      this.totalPaginas = 1;
      this.linhas = [];
      this.carregando = false;
      this.requisicao = 0;
      this.modalAberto = false;
      this.usuarioAberto = null;
      this.salvando = false;
    }

    // Carrega a lista quando a seção passa a ficar ativa.
    $onChanges(mudancas) {
      if (mudancas.ativa && this.ativa) {
        this.carregar();
      }
    }

    // Guarda o termo da busca e volta para a primeira página.
    filtrar(filtro) {
      this.filtro = filtro;
      this.pagina = 1;
      this.carregar();
    }

    // Alterna a ordenação pela coluna e volta para a primeira página.
    ordenarPor(campo) {
      this.ordem = this.estoqueService.alternarOrdem(this.ordem, campo);
      this.pagina = 1;
      this.carregar();
    }

    // Vai para a página pedida.
    irParaPagina(pagina) {
      this.pagina = pagina;
      this.carregar();
    }

    // Ícone do cabeçalho conforme o sentido da ordenação da coluna.
    iconeOrdem(campo) {
      return this.estoqueService.iconeOrdem(this.ordem, campo);
    }

    // Valor de aria-sort do cabeçalho da coluna.
    ariaOrdem(campo) {
      return this.estoqueService.ariaOrdem(this.ordem, campo);
    }

    // O próprio Dono logado não se desativa nem muda o próprio papel (o servidor também recusa).
    isEu(linha) {
      return !!this.usuario && this.usuario.id === linha.id;
    }

    // Só a última consulta vale: a resposta de uma consulta antiga que chega depois é descartada. Se a página pedida passou
    // do fim, pede a última.
    carregar() {
      const numero = ++this.requisicao;
      this.carregando = true;
      return this.painelService.listarUsuarios({
        pagina: this.pagina,
        por_pagina: this.porPagina,
        busca: this.filtro.termo,
        ordem: this.ordem ? this.ordem.campo : null,
        direcao: this.ordem ? (this.ordem.crescente ? 'asc' : 'desc') : null
      }).then((resultado) => {
        if (numero !== this.requisicao) {
          return null;
        }
        const totalPaginas = Math.max(1, Math.ceil(resultado.meta.total / (resultado.meta.porPagina || this.porPagina)));
        if (this.pagina > totalPaginas) {
          this.pagina = totalPaginas;
          return this.carregar();
        }
        this.linhas = resultado.itens;
        this.totalPaginas = totalPaginas;
        this.carregando = false;
        return null;
      }).catch((resposta) => {
        if (numero !== this.requisicao) {
          return;
        }
        this.carregando = false;
        this.avisarErro(resposta);
      });
    }

    // Abre o modal vazio para cadastrar um administrador.
    novo() {
      this.usuarioAberto = null;
      this.modalAberto = true;
    }

    // Edita o próprio registro da linha (só o papel muda; o modal recebe uma cópia nova a cada abertura).
    editar(linha) {
      this.usuarioAberto = Object.assign({}, linha);
      this.modalAberto = true;
    }

    // Fecha o modal.
    fechar() {
      this.modalAberto = false;
    }

    // Em erro o toast avisa e o modal continua aberto.
    salvar(dados) {
      if (this.salvando) {
        return;
      }
      this.salvando = true;
      let chamada = this.painelService.cadastrarUsuario(dados);
      let mensagem = 'Usuário cadastrado.';
      if (dados.id) {
        chamada = this.painelService.alterarPapelUsuario(dados.id, dados.papel);
        mensagem = 'Papel atualizado.';
      }
      chamada
        .then(() => {
          this.modalAberto = false;
          this.onAviso({ texto: mensagem, tipo: 'sucesso' });
          return this.carregar();
        })
        .catch((resposta) => this.avisarErro(resposta))
        .finally(() => {
          this.salvando = false;
        });
    }

    // Reativar é direto; desativar pede confirmação (derruba as sessões abertas dele).
    alternarSituacao(linha) {
      if (!linha.ativo) {
        this.executarSituacao(linha, true).catch(angular.noop);
        return;
      }
      this.onConfirmar({
        confirmacao: {
          titulo: 'Desativar usuário',
          mensagem: 'Desativar "' + linha.nome + '"?',
          detalhe: 'Ele não consegue mais entrar e as sessões abertas dele caem na próxima ação. O histórico é mantido e você pode reativá-lo depois.',
          botao: 'Desativar',
          icone: 'bi-person-slash',
          processando: 'Salvando…',
          executar: () => this.executarSituacao(linha, false)
        }
      });
    }

    // Desativa ou reativa o usuário, avisa por toast e recarrega a lista.
    executarSituacao(linha, ativo) {
      return this.painelService.ativarUsuario(linha.id, ativo).then(() => {
        let texto = 'Usuário desativado.';
        if (ativo) {
          texto = 'Usuário reativado.';
        }
        this.onAviso({ texto: texto, tipo: 'sucesso' });
        return this.carregar();
      }).catch((resposta) => {
        this.avisarErro(resposta);
        return this.$q.reject(resposta);
      });
    }

    // Mostra o erro da API no toast, exceto o 401 (a sessão expirou e o login assume).
    avisarErro(resposta) {
      if (!resposta || resposta.status !== 401) {
        this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
      }
    }

  }

  angular
    .module('luci.secao-usuarios')
    .controller('SecaoUsuariosController', SecaoUsuariosController);
})();
