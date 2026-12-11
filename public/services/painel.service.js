(() => {
  'use strict';

  const ALERTAS_EXIBIDOS = 3;

  // Dados da visão geral do painel e do usuário logado.
  class PainelService {

    // Dependências injetadas pelo AngularJS.
    static get $inject() {
      return ['ApiService', 'EstoqueService'];
    }

    // Guarda o ApiService e o EstoqueService.
    constructor(ApiService, EstoqueService) {
      this.api = ApiService;
      this.estoqueService = EstoqueService;
    }

    // Usuário logado no painel, com papel e áreas.
    usuarioAtual() {
      return this.api.get('/api/usuarios/atual');
    }

    // Altera o nome do usuário logado.
    alterarNome(nome) {
      return this.api.post('/api/usuarios/alterar-nome', { nome: nome });
    }

    // Troca a senha do usuário logado (senha atual, nova e confirmação).
    alterarSenha(senhas) {
      return this.api.post('/api/usuarios/alterar-senha', {
        senha_atual: senhas.atual,
        senha: senhas.nova,
        confirmacao: senhas.confirmacao
      });
    }

    // Duas etapas: iniciar devolve {segredo, uri} (provisório, só na sessão); ativar e gerar devolvem os códigos de recuperação.
    iniciarDuasEtapas() {
      return this.api.post('/api/usuarios/duas-etapas/iniciar', {});
    }

    // Ativa as duas etapas com o código do aplicativo.
    ativarDuasEtapas(codigo) {
      return this.api.post('/api/usuarios/duas-etapas/ativar', { codigo: codigo });
    }

    // Gera novos códigos de recuperação.
    gerarCodigos(codigo) {
      return this.api.post('/api/usuarios/duas-etapas/codigos', { codigo: codigo });
    }

    // Desativa as duas etapas (senha atual e código).
    desativarDuasEtapas(dados) {
      return this.api.post('/api/usuarios/duas-etapas/desativar', { senha_atual: dados.senhaAtual, codigo: dados.codigo });
    }

    // Usuários (só o Dono): lista de administradores paginada no servidor ({itens, meta}), cadastro, troca de papel e ativação.
    listarUsuarios(params) {
      return this.api.getPagina('/api/usuarios', params);
    }

    // dados: {nome, email, senha, papel}; o cadastro do painel é sempre de administrador (tipo 0).
    cadastrarUsuario(dados) {
      return this.api.post('/api/usuarios/cadastrar', { nome: dados.nome, email: dados.email, senha: dados.senha, tipo: 0, papel: dados.papel });
    }

    // Troca o papel do administrador (Dono ou Operador).
    alterarPapelUsuario(id, papel) {
      return this.api.post('/api/usuarios/papel', { id: id, papel: papel });
    }

    // Ativa ou desativa o administrador.
    ativarUsuario(id, ativo) {
      return this.api.post('/api/usuarios/ativar', { id: id, ativo: ativo });
    }

    // Funcionalidades liga/desliga (F03, só o Dono): a lista com o efeito das dependências; salvar devolve a lista atualizada.
    listarFuncionalidades() {
      return this.api.get('/api/funcionalidades');
    }

    // Liga ou desliga uma funcionalidade da loja.
    salvarFuncionalidade(chave, ativo) {
      return this.api.post('/api/funcionalidades/salvar', { chave: chave, ativo: ativo ? 'sim' : 'nao' });
    }

    // Encerra a sessão do painel.
    sair() {
      return this.api.post('/admin/sair', {});
    }

    // Resumo da Visão geral.
    resumo() {
      return this.api.get('/api/painel/resumo');
    }

    // Produtos recentes, com a situação do estoque.
    recentes() {
      return this.api.get('/api/painel/recentes').then((lista) => this.estoqueService.comSituacao(lista || [], 'estoqueTotal'));
    }

    // Variações sem estoque ou com estoque baixo.
    alertas() {
      return this.api.get('/api/painel/alertas').then((lista) => {
        lista = lista || [];
        return {
          total: lista.length,
          itens: lista.slice(0, ALERTAS_EXIBIDOS).map((variacao) => ({
            tipo: variacao.quantidade <= 0 ? 'danger' : 'warn',
            nome: variacao.nomeProduto,
            detalhe: [variacao.sku, variacao.cor, variacao.tamanho].filter((parte) => parte).join(' · '),
            quantidade: variacao.quantidade
          }))
        };
      });
    }

    // Iniciais do nome para o avatar.
    iniciais(nome) {
      const partes = String(nome || '').trim().split(/\s+/).filter((parte) => parte);
      if (!partes.length) {
        return 'AD';
      }
      const ultima = partes.length > 1 ? partes[partes.length - 1][0] : '';
      return (partes[0][0] + ultima).toUpperCase();
    }

  }

  angular
    .module('luci.core')
    .service('PainelService', PainelService);
})();
