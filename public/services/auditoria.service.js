(() => {
  'use strict';

  // Ações auditadas (as mesmas de ModelAuditoria::ACOES no servidor) para o filtro da seção.
  const ACOES = [
    { valor: null, rotulo: 'Todas as ações' },
    { valor: 'produto.preco', rotulo: 'Preço do produto alterado' },
    { valor: 'produto.status', rotulo: 'Situação do produto alterada' },
    { valor: 'usuario.cadastro', rotulo: 'Usuário cadastrado' },
    { valor: 'usuario.nome', rotulo: 'Nome do usuário alterado' },
    { valor: 'usuario.senha', rotulo: 'Senha do usuário alterada' },
    { valor: 'usuario.2fa_ativar', rotulo: 'Duas etapas ativadas' },
    { valor: 'usuario.2fa_desativar', rotulo: 'Duas etapas desativadas' },
    { valor: 'usuario.2fa_codigos', rotulo: 'Códigos de recuperação gerados' },
    { valor: 'conta.salvar', rotulo: 'Conta bancária salva' },
    { valor: 'conta.remover', rotulo: 'Conta bancária excluída' },
    { valor: 'recebimento.salvar', rotulo: 'Meio de pagamento salvo' },
    { valor: 'recebimento.remover', rotulo: 'Meio de pagamento excluído' },
    { valor: 'transportadora.salvar', rotulo: 'Transportadora salva' },
    { valor: 'transportadora.remover', rotulo: 'Transportadora excluída' },
    { valor: 'pedido.confirmar', rotulo: 'Pagamento do pedido confirmado' },
    { valor: 'pedido.cancelar', rotulo: 'Pedido cancelado' },
    { valor: 'pedido.estornar', rotulo: 'Estorno do pedido feito' },
    { valor: 'pedido.exportar', rotulo: 'Pedidos exportados em CSV' },
    { valor: 'devolucao.avaliar', rotulo: 'Devolução avaliada' }
  ];

  const ENTIDADES = {
    produto: 'Produto',
    usuario: 'Usuário',
    conta: 'Conta bancária',
    recebimento: 'Meio de pagamento',
    transportadora: 'Transportadora',
    pedido: 'Pedido',
    devolucao: 'Devolução'
  };

  // Rótulo de cada campo gravado no antes e no depois; campo desconhecido aparece com o próprio nome.
  const CAMPOS = {
    nome: 'Nome',
    email: 'E-mail',
    tipo: 'Tipo',
    senha: 'Senha',
    duasEtapas: 'Verificação em duas etapas',
    codigosRecuperacao: 'Códigos de recuperação',
    titular: 'Titular',
    documento: 'Documento',
    banco: 'Banco',
    tipoChave: 'Tipo da chave',
    chave: 'Chave PIX',
    ativo: 'Ativo',
    idConta: 'Conta (nº)',
    cep: 'CEP',
    situacao: 'Situação',
    pagamento: 'Pagamento',
    envio: 'Envio',
    de: 'Período: de',
    ate: 'Período: até',
    devolucao: 'Só com devolução',
    busca: 'Busca',
    linhas: 'Pedidos exportados',
    observacao: 'Observação',
    preco: 'Preço',
    precoPromocional: 'Preço promocional',
    status: 'Situação na vitrine'
  };

  const CAMPOS_DINHEIRO = ['preco', 'precoPromocional'];

  // Auditoria no painel (só leitura): lista paginada no servidor, detalhe com o antes e o depois e os autores para o filtro.
  class AuditoriaService {

    static get $inject() {
      return ['ApiService'];
    }

    constructor(ApiService) {
      this.api = ApiService;
      this.acoes = ACOES;
    }

    // params: {acao, autor ('sistema' ou id), de, ate, pagina, por_pagina, busca, ordem, direcao}; devolve {itens, meta}.
    listarPagina(params) {
      return this.api.getPagina('/api/auditoria', params);
    }

    detalhe(id) {
      return this.api.get('/api/auditoria/detalhe?id=' + encodeURIComponent(id));
    }

    autores() {
      return this.api.get('/api/auditoria/autores');
    }

    // "pedido" + 12 vira "Pedido nº 12".
    rotuloRegistro(registro) {
      const nome = ENTIDADES[registro.entidade] || registro.entidade;
      if (registro.idEntidade === null || registro.idEntidade === undefined) {
        return nome;
      }
      return nome + ' nº ' + registro.idEntidade;
    }

    // Junta o antes e o depois (objetos campo => valor) numa lista de linhas {campo, rotulo, antes, depois} para a tabela lado a lado.
    campos(registro) {
      const antes = (registro && registro.antes) || {};
      const depois = (registro && registro.depois) || {};
      const nomes = Object.keys(antes);
      Object.keys(depois).forEach((nome) => {
        if (nomes.indexOf(nome) < 0) {
          nomes.push(nome);
        }
      });
      return nomes.map((nome) => ({
        campo: nome,
        rotulo: CAMPOS[nome] || nome,
        antes: this.formatarValor(nome, antes[nome]),
        depois: this.formatarValor(nome, depois[nome])
      }));
    }

    formatarValor(campo, valor) {
      if (valor === null || valor === undefined || valor === '') {
        return '—';
      }
      if (valor === true) {
        return 'Sim';
      }
      if (valor === false) {
        return 'Não';
      }
      if (CAMPOS_DINHEIRO.indexOf(campo) >= 0 && typeof valor === 'number') {
        return valor.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
      }
      return String(valor);
    }

    // "2026-11-09 15:30:00" vira "09/11/2026 15:30"; a data vem no fuso da loja.
    formatarData(texto) {
      const partes = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(String(texto || ''));
      if (!partes) {
        return '';
      }
      return partes[3] + '/' + partes[2] + '/' + partes[1] + ' ' + partes[4] + ':' + partes[5];
    }

  }

  angular
    .module('luci.core')
    .service('AuditoriaService', AuditoriaService);
})();
