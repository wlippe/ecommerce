(() => {
  'use strict';

  // <app-modal-arrependimento aberto="..." pedido="ModelPedido" on-fechar on-confirmar="fn(dados, fotos, aviso)">: solicitação de
  // devolução ou troca do cliente (E45). Tipo (devolução ou troca), motivo (arrependimento, defeito, tamanho, outro), quantidade por
  // item, na troca a cor e o tamanho desejados (mesmo produto, só opções com disponível; nada é reservado agora), descrição e até
  // 3 fotos. on-confirmar devolve a promessa do envio (quem abriu fecha o modal no sucesso; no erro ele continua aberto e o
  // container avisa pelo toast); com aviso preenchido (dados nulos) só pede o toast de orientação.
  const TAMANHO_MOTIVO = 500;
  const MAXIMO_FOTOS = 3;
  const TAMANHO_MAXIMO_FOTO = 5242880;
  const TIPOS_FOTO = ['image/jpeg', 'image/png', 'image/webp'];

  angular
    .module('luci.modal-arrependimento', ['luci.core', 'luci.modal'])
    .component('appModalArrependimento', {
      templateUrl: '/public/components/modal-arrependimento/modal-arrependimento.html',
      bindings: {
        aberto: '<',
        pedido: '<',
        onFechar: '&',
        onConfirmar: '&'
      },
      controller: 'ModalArrependimentoController'
    });

  class ModalArrependimentoController {

    // Dependências injetadas pelo Angular.
    static get $inject() {
      return ['$q', '$element', '$scope', 'CatalogoService'];
    }

    // Guarda os serviços e inicia o formulário de solicitação.
    constructor($q, $element, $scope, CatalogoService) {
      this.$q = $q;
      this.$element = $element;
      this.$scope = $scope;
      this.catalogoService = CatalogoService;
      this.tamanhoMotivo = TAMANHO_MOTIVO;
      this.tipo = 'devolucao';
      this.categoria = 'arrependimento';
      this.categoriasDisponiveis = [];
      this.motivo = '';
      this.itens = [];
      this.fotos = [];
      this.processando = false;
    }

    // Liga o campo de fotos ao tratamento de arquivos.
    $postLink() {
      const campo = this.$element[0].querySelector('#solicitacaoFotos');
      if (campo) {
        campo.addEventListener('change', () => this.$scope.$applyAsync(() => this.lerFotos(campo)));
      }
    }

    // Cada abertura começa em branco, com as categorias que o pedido ainda permite.
    $onChanges(mudancas) {
      if (mudancas.aberto && this.aberto) {
        this.tipo = 'devolucao';
        this.motivo = '';
        this.fotos = [];
        const campo = this.$element[0].querySelector('#solicitacaoFotos');
        if (campo) {
          campo.value = '';
        }
        this.itens = ((this.pedido && this.pedido.itens) || []).map((item) => ({
          id: item.id, idProduto: item.idProduto, idVariacao: item.idVariacao, produto: item.produto, cor: item.cor,
          tamanho: item.tamanho, max: item.quantidade, quantidade: null, variacao: '', opcoes: [], carregando: false
        }));
        this.montarCategorias();
      }
    }

    // Antes da entrega só vale o arrependimento; depois, defeito (90 dias) e tamanho/outro (7 dias) conforme o prazo; o servidor confere.
    montarCategorias() {
      const pedido = this.pedido || {};
      const entregue = !!pedido.entregueEm;
      const lista = [];
      if (pedido.arrependimento && this.tipo === 'devolucao') {
        lista.push({ valor: 'arrependimento', rotulo: 'Arrependimento (até 7 dias, CDC art. 49)' });
      }
      if (entregue && pedido.solicitacao) {
        lista.push({ valor: 'defeito', rotulo: 'Defeito no produto (até 90 dias, CDC art. 26)' });
      }
      if (entregue && pedido.arrependimento) {
        lista.push({ valor: 'tamanho', rotulo: 'Tamanho ou caimento (até 7 dias)' });
        lista.push({ valor: 'outro', rotulo: 'Outro motivo (até 7 dias)' });
      }
      this.categoriasDisponiveis = lista;
      if (!lista.some((c) => c.valor === this.categoria)) {
        this.categoria = lista.length ? lista[0].valor : null;
      }
    }

    // Atualiza as categorias e, na troca, carrega as opções de cada item.
    mudarTipo() {
      this.montarCategorias();
      if (this.tipo === 'troca') {
        this.itens.forEach((item) => this.carregarOpcoes(item));
      }
    }

    // Opções da troca: cor e tamanho do mesmo produto com disponível, menos o que o cliente já recebeu.
    carregarOpcoes(item) {
      if (!item.idProduto || item.opcoes.length || item.carregando) {
        return;
      }
      item.carregando = true;
      this.catalogoService.obter(item.idProduto)
        .then((produto) => {
          const opcoes = [];
          ((produto && produto.cores) || []).forEach((cor) => {
            Object.keys(cor.variacoes || {}).forEach((tamanho) => {
              const id = cor.variacoes[tamanho];
              if (id !== item.idVariacao && (cor.estoque[tamanho] || 0) > 0) {
                opcoes.push({ id: id, rotulo: cor.nome + ' · ' + tamanho + ' (' + cor.estoque[tamanho] + ' disp.)' });
              }
            });
          });
          item.opcoes = opcoes;
        })
        .catch(() => {
          item.opcoes = [];
        })
        .finally(() => {
          item.carregando = false;
        });
    }

    // Confere quantidade, tipo e tamanho das fotos escolhidas.
    lerFotos(campo) {
      const escolhidas = Array.from(campo.files || []);
      if (escolhidas.length > MAXIMO_FOTOS || escolhidas.some((f) => f.size > TAMANHO_MAXIMO_FOTO || TIPOS_FOTO.indexOf(f.type) < 0)) {
        campo.value = '';
        this.fotos = [];
        this.avisar('Envie até ' + MAXIMO_FOTOS + ' fotos JPG, PNG ou WEBP de até 5 MB.');
        return;
      }
      this.fotos = escolhidas;
    }

    // Pede ao container um toast de aviso, sem enviar nada.
    avisar(texto) {
      this.onConfirmar({ dados: null, fotos: null, aviso: texto });
    }

    // Monta os campos do formulário e confere o básico; o servidor valida tudo de novo.
    montarDados() {
      const dados = { tipo: this.tipo, categoria: this.categoria, descricao: String(this.motivo || '').trim() };
      let algum = false;
      for (const item of this.itens) {
        const quantidade = Number(item.quantidade) || 0;
        if (quantidade < 1) {
          continue;
        }
        if (quantidade > item.max) {
          this.avisar('Informe de 0 a ' + item.max + ' unidades de ' + item.produto + '.');
          return null;
        }
        if (this.tipo === 'troca' && !item.variacao) {
          this.avisar('Escolha a cor e o tamanho desejados para ' + item.produto + '.');
          return null;
        }
        dados['quantidade_' + item.id] = quantidade;
        if (this.tipo === 'troca') {
          dados['variacao_' + item.id] = item.variacao;
        }
        algum = true;
      }
      if (!algum) {
        this.avisar('Escolha ao menos um item e a quantidade.');
        return null;
      }
      if (this.categoria === 'defeito' && (!dados.descricao || !this.fotos.length)) {
        this.avisar('No defeito, descreva o problema e envie ao menos uma foto.');
        return null;
      }
      return dados;
    }

    // Valida o formulário e envia a solicitação ao container.
    confirmar() {
      if (this.processando || !this.categoria) {
        return;
      }
      const dados = this.montarDados();
      if (dados === null) {
        return;
      }
      this.processando = true;
      this.$q.when(this.onConfirmar({ dados: dados, fotos: this.fotos }))
        .catch(angular.noop)
        .finally(() => {
          this.processando = false;
        });
    }

  }

  angular
    .module('luci.modal-arrependimento')
    .controller('ModalArrependimentoController', ModalArrependimentoController);
})();
