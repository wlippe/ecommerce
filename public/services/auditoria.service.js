(() => {
  'use strict';

  // Ações auditadas (as mesmas de ModelAuditoria::ACOES no servidor) para o filtro da seção.
  const ACOES = [
    { valor: null, rotulo: 'Todas as ações' },
    { valor: 'produto.preco', rotulo: 'Preço do produto alterado' },
    { valor: 'produto.status', rotulo: 'Situação do produto alterada' },
    { valor: 'produto.custo', rotulo: 'Custo do produto alterado' },
    { valor: 'usuario.cadastro', rotulo: 'Usuário cadastrado' },
    { valor: 'usuario.nome', rotulo: 'Nome do usuário alterado' },
    { valor: 'usuario.senha', rotulo: 'Senha do usuário alterada' },
    { valor: 'usuario.2fa_ativar', rotulo: 'Duas etapas ativadas' },
    { valor: 'usuario.2fa_desativar', rotulo: 'Duas etapas desativadas' },
    { valor: 'usuario.2fa_codigos', rotulo: 'Códigos de recuperação gerados' },
    { valor: 'usuario.ativo', rotulo: 'Usuário ativado ou desativado' },
    { valor: 'usuario.papel', rotulo: 'Papel do usuário alterado' },
    { valor: 'conta.salvar', rotulo: 'Conta bancária salva' },
    { valor: 'conta.remover', rotulo: 'Conta bancária excluída' },
    { valor: 'recebimento.salvar', rotulo: 'Meio de pagamento salvo' },
    { valor: 'recebimento.remover', rotulo: 'Meio de pagamento excluído' },
    { valor: 'transportadora.salvar', rotulo: 'Transportadora salva' },
    { valor: 'transportadora.remover', rotulo: 'Transportadora excluída' },
    { valor: 'pedido.confirmar', rotulo: 'Pagamento do pedido confirmado' },
    { valor: 'pedido.cancelar', rotulo: 'Pedido cancelado' },
    { valor: 'pedido.estornar', rotulo: 'Estorno do pedido (manual ou pelo Mercado Pago)' },
    { valor: 'pedido.exportar', rotulo: 'Pedidos exportados em CSV' },
    { valor: 'devolucao.avaliar', rotulo: 'Devolução avaliada' },
    { valor: 'devolucao.estornar', rotulo: 'Estorno dos itens da devolução' },
    { valor: 'devolucao.trocar', rotulo: 'Pedido de troca criado' },
    { valor: 'incidente.salvar', rotulo: 'Incidente de segurança salvo' },
    { valor: 'usuario.excluir', rotulo: 'Conta excluída pelo titular' },
    { valor: 'cliente.ver', rotulo: 'Cliente consultado no painel' },
    { valor: 'cliente.reenviar', rotulo: 'Confirmação de e-mail reenviada ao cliente' },
    { valor: 'entrega.gerar', rotulo: 'Etiqueta do Melhor Envio comprada' },
    { valor: 'entrega.cancelar', rotulo: 'Etiqueta do Melhor Envio cancelada' },
    { valor: 'cupom.salvar', rotulo: 'Cupom salvo' },
    { valor: 'cupom.remover', rotulo: 'Cupom excluído' },
    { valor: 'newsletter.exportar', rotulo: 'Inscritos da newsletter exportados em CSV' },
    { valor: 'newsletter.descadastrar', rotulo: 'Inscrito da newsletter descadastrado' },
    { valor: 'campanha.salvar', rotulo: 'Campanha de e-mail salva' },
    { valor: 'campanha.iniciar', rotulo: 'Campanha de e-mail iniciada' },
    { valor: 'campanha.cancelar', rotulo: 'Campanha de e-mail cancelada' },
    { valor: 'promocao.salvar', rotulo: 'Promoção automática salva' },
    { valor: 'promocao.remover', rotulo: 'Promoção automática excluída' },
    { valor: 'avaliacao.moderar', rotulo: 'Avaliação moderada (aprovada ou recusada)' },
    { valor: 'avaliacao.responder', rotulo: 'Resposta da loja a uma avaliação' },
    { valor: 'duvida.responder', rotulo: 'Resposta da loja a uma dúvida do produto' },
    { valor: 'duvida.recusar', rotulo: 'Dúvida do produto recusada' },
    { valor: 'funcionalidade.salvar', rotulo: 'Funcionalidade ligada ou desligada' }
  ];

  const ENTIDADES = {
    produto: 'Produto',
    usuario: 'Usuário',
    conta: 'Conta bancária',
    recebimento: 'Meio de pagamento',
    transportadora: 'Transportadora',
    pedido: 'Pedido',
    devolucao: 'Devolução',
    incidente: 'Incidente',
    entrega: 'Etiqueta',
    cupom: 'Cupom',
    promocao: 'Promoção',
    avaliacao: 'Avaliação',
    duvida: 'Dúvida do produto',
    inscricao: 'Inscrição da newsletter',
    campanha: 'Campanha de e-mail',
    funcionalidade: 'Funcionalidade'
  };

  // Rótulo de cada campo gravado no antes e no depois; campo desconhecido aparece com o próprio nome.
  const CAMPOS = {
    assunto: 'Assunto',
    funcionalidade: 'Funcionalidade',
    segmento: 'Público',
    tamanhoMensagem: 'Tamanho da mensagem (caracteres)',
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
    papel: 'Papel',
    idConta: 'Conta (nº)',
    cep: 'CEP',
    situacao: 'Situação',
    pagamento: 'Pagamento',
    envio: 'Envio',
    de: 'Período: de',
    ate: 'Período: até',
    devolucao: 'Só com devolução',
    busca: 'Busca',
    linhas: 'Linhas exportadas',
    observacao: 'Observação',
    preco: 'Preço',
    precoPromocional: 'Preço promocional',
    status: 'Situação na vitrine',
    ocorridoEm: 'Ocorrido em',
    anpd: 'Comunicação à ANPD',
    titulares: 'Comunicação aos titulares',
    conta: 'Conta',
    valorEstornado: 'Valor estornado',
    modoEstorno: 'Forma do estorno',
    pedido: 'Pedido',
    servico: 'Serviço',
    custo: 'Custo',
    codigo: 'Código',
    valor: 'Valor (% ou R$)',
    minimo: 'Compra mínima (R$)',
    inicio: 'Válido a partir de',
    fim: 'Válido até',
    limiteTotal: 'Limite de usos',
    limiteCliente: 'Limite por cliente',
    primeiraCompra: 'Só primeira compra',
    acumula: 'Acumula com promoção',
    categoria: 'Categoria (nº)',
    combo: '2ª categoria do combo (nº)',
    compre: 'Compre',
    pague: 'Pague',
    percentual: 'Percentual (%)',
    ordem: 'Prioridade',
    motivo: 'Motivo da recusa',
    resposta: 'Resposta da loja'
  };

  const CAMPOS_DINHEIRO = ['preco', 'precoPromocional', 'valorEstornado', 'custo'];

  // Auditoria no painel (só leitura): lista paginada no servidor, detalhe com o antes e o depois e os autores para o filtro.
  class AuditoriaService {

    // Dependências injetadas pelo AngularJS.
    static get $inject() {
      return ['ApiService'];
    }

    // Guarda o ApiService.
    constructor(ApiService) {
      this.api = ApiService;
      this.acoes = ACOES;
    }

    // params: {acao, autor ('sistema' ou id), de, ate, pagina, por_pagina, busca, ordem, direcao}; devolve {itens, meta}.
    listarPagina(params) {
      return this.api.getPagina('/api/auditoria', params);
    }

    // Registro de auditoria com o antes e o depois.
    detalhe(id) {
      return this.api.get('/api/auditoria/detalhe?id=' + encodeURIComponent(id));
    }

    // Usuários que já têm registros, para o filtro de autor.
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

    // Texto exibido de um valor do antes/depois (vazio vira traço; sim/não e datas são formatados).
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
