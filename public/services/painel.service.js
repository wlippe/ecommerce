(() => {
  'use strict';

  const ALERTAS_EXIBIDOS = 3;

  // Dados da visão geral do painel e do usuário logado.
  class PainelService {

    static get $inject() {
      return ['ApiService', 'EstoqueService'];
    }

    constructor(ApiService, EstoqueService) {
      this.api = ApiService;
      this.estoqueService = EstoqueService;
    }

    usuarioAtual() {
      return this.api.get('/api/usuarios/atual');
    }

    alterarNome(nome) {
      return this.api.post('/api/usuarios/alterar-nome', { nome: nome });
    }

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

    ativarDuasEtapas(codigo) {
      return this.api.post('/api/usuarios/duas-etapas/ativar', { codigo: codigo });
    }

    gerarCodigos(codigo) {
      return this.api.post('/api/usuarios/duas-etapas/codigos', { codigo: codigo });
    }

    desativarDuasEtapas(dados) {
      return this.api.post('/api/usuarios/duas-etapas/desativar', { senha_atual: dados.senhaAtual, codigo: dados.codigo });
    }

    sair() {
      return this.api.post('/admin/sair', {});
    }

    resumo() {
      return this.api.get('/api/painel/resumo');
    }

    recentes() {
      return this.api.get('/api/painel/recentes').then((lista) => this.estoqueService.comSituacao(lista || [], 'estoqueTotal'));
    }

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
