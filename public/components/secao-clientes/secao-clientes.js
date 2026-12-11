(() => {
  'use strict';

  // <app-secao-clientes ativa="secao === 'clientes'" on-abrir-pedido="fn(id)" on-aviso="fn(texto, tipo)">: seção com estado e carga próprios
  // (convenção das seções novas do painel). Clientes da loja com o nº de pedidos, o total pago e o último pedido: lista paginada, buscada
  // (nome ou e-mail), filtrada (e-mail confirmado) e ordenada no servidor; recarrega ao abrir a seção. O olho abre o <app-modal-cliente>
  // (consultar grava na auditoria); o olho de um pedido dele fecha o modal e pede ao container para abrir o pedido na seção Pedidos.
  const COLUNAS = [
    { campo: 'nome', rotulo: 'Nome' },
    { campo: 'email', rotulo: 'E-mail' },
    { campo: null, rotulo: 'E-mail confirmado' },
    { campo: 'pedidos', rotulo: 'Pedidos' },
    { campo: 'totalPago', rotulo: 'Total pago' },
    { campo: 'ultimoPedido', rotulo: 'Último pedido' },
    { campo: 'criadoEm', rotulo: 'Cadastro' }
  ];

  const FILTROS = [
    { valor: null, rotulo: 'Todos os clientes' },
    { valor: 'sim', rotulo: 'E-mail confirmado' },
    { valor: 'nao', rotulo: 'E-mail não confirmado' }
  ];

  const ATRASO_BUSCA = 400;

  angular
    .module('luci.secao-clientes', ['luci.core', 'luci.status', 'luci.modal-cliente'])
    .component('appSecaoClientes', {
      templateUrl: '/public/components/secao-clientes/secao-clientes.html',
      bindings: {
        ativa: '<',
        onAbrirPedido: '&',
        onAviso: '&'
      },
      controller: 'SecaoClientesController'
    });

  class SecaoClientesController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['ApiService', 'ClienteService', 'EstoqueService', 'PedidoService', 'PAINEL_CONFIG'];
    }

    // Guarda as dependências e inicia o estado da tela.
    constructor(ApiService, ClienteService, EstoqueService, PedidoService, PAINEL_CONFIG) {
      this.api = ApiService;
      this.clienteService = ClienteService;
      this.estoqueService = EstoqueService;
      this.pedidoService = PedidoService;
      this.porPagina = PAINEL_CONFIG.porPagina;
      this.colunas = COLUNAS;
      this.filtros = FILTROS;
      this.atrasoBusca = ATRASO_BUSCA;
      this.verificado = null;
      this.filtro = { termo: '' };
      this.ordem = null;
      this.pagina = 1;
      this.totalPaginas = 1;
      this.linhas = [];
      this.carregando = false;
      this.requisicao = 0;
      this.modalAberto = false;
      this.cliente = null;
      this.carregandoCliente = false;
      this.requisicaoCliente = 0;
      this.reenviando = false;
    }

    // Recarrega a lista ao abrir a seção.
    $onChanges(mudancas) {
      if (mudancas.ativa && this.ativa) {
        this.carregar();
      }
    }

    // Aplica a busca da tabela e volta para a página 1.
    filtrar(filtro) {
      this.filtro = filtro;
      this.pagina = 1;
      this.carregar();
    }

    // Aplica a mudança de um filtro e volta para a página 1.
    mudarFiltro() {
      this.pagina = 1;
      this.carregar();
    }

    // Alterna a ordem da coluna (crescente ou decrescente) e volta para a página 1.
    ordenarPor(campo) {
      this.ordem = this.estoqueService.alternarOrdem(this.ordem, campo);
      this.pagina = 1;
      this.carregar();
    }

    // Vai para a página pedida da lista.
    irParaPagina(pagina) {
      this.pagina = pagina;
      this.carregar();
    }

    // Ícone do cabeçalho conforme a ordem atual da coluna.
    iconeOrdem(campo) {
      return this.estoqueService.iconeOrdem(this.ordem, campo);
    }

    // Valor de aria-sort do cabeçalho conforme a ordem atual da coluna.
    ariaOrdem(campo) {
      return this.estoqueService.ariaOrdem(this.ordem, campo);
    }

    // Só a última consulta vale: a resposta de uma consulta antiga que chega depois é descartada. Se a página pedida passou
    // do fim, pede a última.
    carregar() {
      const numero = ++this.requisicao;
      this.carregando = true;
      return this.clienteService.listarPainel({
        pagina: this.pagina,
        por_pagina: this.porPagina,
        busca: this.filtro.termo,
        verificado: this.verificado,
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
        this.linhas = resultado.itens.map((c) => Object.assign({}, c, {
          ultimoPedido: c.ultimoPedidoEm ? this.pedidoService.formatarData(c.ultimoPedidoEm, true) : '—',
          cadastro: this.pedidoService.formatarData(c.criadoEm, true)
        }));
        this.totalPaginas = totalPaginas;
        this.carregando = false;
        return null;
      }).catch((resposta) => {
        if (numero !== this.requisicao) {
          return;
        }
        this.carregando = false;
        if (!resposta || resposta.status !== 401) {
          this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
        }
      });
    }

    // Abre o modal e busca o cliente; se o modal for fechado antes da resposta, ela é descartada.
    ver(linha) {
      const numero = ++this.requisicaoCliente;
      this.cliente = null;
      this.carregandoCliente = true;
      this.modalAberto = true;
      this.clienteService.detalharPainel(linha.id)
        .then((cliente) => {
          if (numero === this.requisicaoCliente) {
            this.cliente = cliente;
            this.carregandoCliente = false;
          }
        })
        .catch((resposta) => {
          if (numero !== this.requisicaoCliente) {
            return;
          }
          this.fechar();
          if (!resposta || resposta.status !== 401) {
            this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
          }
        });
    }

    // Reenvia o link de confirmação e avisa por toast; o cliente continua aberto (recarregar o detalhe gravaria outra consulta na auditoria).
    reenviar() {
      const cliente = this.cliente;
      if (!cliente || this.reenviando) {
        return;
      }
      this.reenviando = true;
      this.clienteService.reenviarPainel(cliente.id).then(() => {
        this.reenviando = false;
        this.onAviso({ texto: 'E-mail de confirmação reenviado.', tipo: 'sucesso' });
      }).catch((resposta) => {
        this.reenviando = false;
        if (!resposta || resposta.status !== 401) {
          this.onAviso({ texto: this.api.mensagemErro(resposta), tipo: 'erro' });
        }
      });
    }

    // Fecha o modal e pede ao container para abrir o pedido na seção Pedidos.
    abrirPedido(id) {
      this.fechar();
      this.onAbrirPedido({ id: id });
    }

    // Fecha o modal e descarta a resposta do cliente que ainda não chegou.
    fechar() {
      this.requisicaoCliente++;
      this.modalAberto = false;
      this.carregandoCliente = false;
      this.cliente = null;
    }

  }

  angular
    .module('luci.secao-clientes')
    .controller('SecaoClientesController', SecaoClientesController);
})();
