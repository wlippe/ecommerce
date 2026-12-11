(() => {
  'use strict';

  // <app-produto-pagina id-produto="N">: página /produto/<slug>-<id> (raiz da tela): galeria, cor, tamanho, estoque disponível,
  // "Adicionar ao carrinho" (toast no próprio container) e WhatsApp. Blocos isolados (E41): ampliar imagem, guia de tamanhos,
  // relacionados, compartilhar e calcular frete (cada um com o seu bloco de métodos e do template). O que aparece vem de Personalizar site (modal*, LojaService.modal).
  // O conteúdo escrito pelo servidor dentro da tag (SEO e sem JavaScript) some quando o componente carrega.
  // Parcelamento (E25, bloco isolado): "em até Nx de R$ X sem juros" pela meta "parcelamento" que a view escreve só com o cartão
  // ativo (parcelas máximas e valor mínimo da parcela); cálculo local, sem o SDK do Mercado Pago.
  const CHAVE_CEP = 'luci.carrinho.cep';
  const META_PARCELAMENTO = document.querySelector('meta[name="parcelamento"]');

  angular
    .module('luci.produto-pagina', ['luci.core', 'luci.toast', 'luci.modal', 'luci.produto-card'])
    .component('appProdutoPagina', {
      templateUrl: '/public/components/produto-pagina/produto-pagina.html',
      bindings: {
        idProduto: '@'
      },
      controller: 'ProdutoPaginaController'
    });

  class ProdutoPaginaController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$scope', '$window', 'ApiService', 'CatalogoService', 'CarrinhoService', 'LojaService', 'PedidoService', 'FreteService', 'FavoritoService', 'ClienteService', 'AvaliacaoService', 'LOJA'];
    }

    // Guarda os serviços e o estado inicial da página (galeria, frete, avaliações, perguntas e aviso de reposição).
    constructor($scope, $window, ApiService, CatalogoService, CarrinhoService, LojaService, PedidoService, FreteService, FavoritoService, ClienteService, AvaliacaoService, LOJA) {
      this.$scope = $scope;
      this.$window = $window;
      this.api = ApiService;
      this.catalogoService = CatalogoService;
      this.carrinhoService = CarrinhoService;
      this.lojaService = LojaService;
      this.loja = LOJA;
      this.pedidoService = PedidoService;
      this.freteService = FreteService;
      this.exibirCard = LojaService.cardDaPagina();
      this.opcoes = LojaService.modalPadrao;

      this.produto = null;
      this.carregando = true;
      this.erro = false;
      this.termo = '';
      this.grade = [];
      this.indiceImagem = 0;
      this.corSelecionada = null;
      this.tamanhoSelecionado = null;
      this.promo = false;
      this.link = '#';
      this.notificacao = null;
      this.quantidadeCarrinho = 0;
      this.adicionando = false;

      this.zoomAberto = false;
      this.guiaAberto = false;
      this.relacionados = [];
      this.tamanhosCard = [];
      this.filtrosCard = CatalogoService.filtrosVazios();
      this.cep = this.lerCep();
      this.cotando = false;
      this.opcoesFrete = [];
      this.consultouFrete = false;
      this.parcelamento = null;
      // E51: "Avise-me quando chegar". Com false (desligar a funcionalidade) cor e tamanho sem disponível voltam a ficar desabilitados.
      this.permiteAviso = LOJA.temFuncionalidade('reposicao');
      this.avisando = false;
      this.avisados = {};
      this.favoritoService = FavoritoService;
      this.clienteService = ClienteService;
      this.teclaZoom = this.teclaZoom.bind(this);

      // E54: avaliações aprovadas (lista paginada com "Ver mais") e a foto de avaliação ampliada. Sem o serviço, o bloco some.
      this.avaliacaoService = AvaliacaoService;
      this.avaliacoes = [];
      this.avaliacoesPagina = 0;
      this.avaliacoesTotal = 0;
      this.avaliacoesCarregando = false;
      this.avaliacoesErro = false;
      this.fotoAvaliacao = null;

      // E58: perguntas sobre o produto (publicadas paginadas, as do próprio cliente e o formulário). Para desligar, tire este bloco, o
      // bloco "E58" do template e as chamadas "E58" abaixo.
      this.duvidas = [];
      this.duvidasPagina = 0;
      this.duvidasTotal = 0;
      this.duvidasCarregando = false;
      this.duvidasErro = false;
      this.minhasDuvidas = [];
      this.logado = false;
      this.pergunta = '';
      this.perguntando = false;
      this.limitePergunta = AvaliacaoService.limitePergunta;
    }

    // Carrega a loja, a quantidade do carrinho e o produto; com o produto, monta a tela e busca relacionados, avaliações e perguntas.
    $onInit() {
      // Sem a configuração (erro), a página usa o padrão.
      this.lojaService.obter().then((loja) => {
        this.opcoes = this.lojaService.modal(loja);
        this.atualizar();
      }).catch(angular.noop);

      this.carrinhoService.listar().then((itens) => {
        this.quantidadeCarrinho = this.carrinhoService.contar(itens);
      }).catch(angular.noop);

      this.catalogoService.obter(this.idProduto)
        .then((produto) => {
          this.produto = produto;
          this.iniciar();
          this.carregarRelacionados();
          if (this.loja.temFuncionalidade('avaliacoes')) {
            this.carregarAvaliacoes();
          }
          if (this.loja.temFuncionalidade('duvidas')) {
            this.carregarDuvidas();
            this.carregarMinhasDuvidas();
          }
        })
        .catch((resposta) => {
          // 404: o produto saiu da loja depois de a página abrir; outro erro é falha técnica
          this.erro = !(resposta && resposta.status === 404);
        })
        .finally(() => {
          this.carregando = false;
        });
    }

    // Remove o listener de teclado do zoom.
    $onDestroy() {
      this.$window.removeEventListener('keydown', this.teclaZoom);
    }

    // Define grade, cor inicial (a primeira com estoque), promoção e parcelamento do produto recém-carregado.
    iniciar() {
      const produto = this.produto;
      this.grade = this.catalogoService.gradeDoProduto(produto, []);
      const comEstoque = produto.cores.find((cor) => this.estoqueCor(cor) > 0);
      this.promo = this.catalogoService.ehPromocao(produto);
      this.parcelamento = this.calcularParcelamento(this.promo ? produto.precoPromocional : produto.preco);
      this.corSelecionada = comEstoque || produto.cores[0] || null;
      this.tamanhoSelecionado = null;
      this.indiceImagem = 0;
      this.atualizar();
    }

    // Parcelamento (E25): o mesmo limite do checkout (ModelRecebimento::getParcelasPermitidas): o máximo do cartão, sem parcela
    // abaixo do valor mínimo; com menos de 2 parcelas não mostra nada. Devolve {parcelas, valor} ou null.
    calcularParcelamento(preco) {
      if (!META_PARCELAMENTO) {
        return null;
      }
      const maximo = parseInt(META_PARCELAMENTO.dataset.parcelas, 10) || 1;
      const minima = Math.round((parseFloat(META_PARCELAMENTO.dataset.minima) || 0) * 100);
      const centavos = Math.round((Number(preco) || 0) * 100);
      let parcelas = Math.min(Math.max(maximo, 1), 12);
      if (minima > 0) {
        parcelas = Math.min(parcelas, Math.floor(centavos / minima));
      }
      if (parcelas < 2) {
        return null;
      }
      return { parcelas: parcelas, valor: Math.ceil(centavos / parcelas) / 100 };
    }

    // Enter na busca da navbar leva ao catálogo com o termo; digitar não sai da página.
    buscar(termo) {
      const texto = (termo || '').trim();
      if (texto) {
        this.$window.location.href = '/?busca=' + encodeURIComponent(texto);
      }
    }

    // tipo: 'sucesso', 'aviso' ou 'erro' (cor do toast).
    avisar(texto, tipo) {
      this.notificacao = { tipo: tipo || 'erro', texto: texto };
    }

    // Passa a imagem da galeria para a próxima ou a anterior, em círculo.
    passarImagem(passo) {
      const total = this.produto.imagens.length;
      if (total > 0) {
        this.indiceImagem = (this.indiceImagem + passo + total) % total;
      }
    }

    // Estoque disponível somado de todos os tamanhos da cor.
    estoqueCor(cor) {
      return this.catalogoService.estoqueCor(cor);
    }

    // Disponível do tamanho na cor selecionada (0 sem cor).
    qtd(tamanho) {
      if (!this.corSelecionada) {
        return 0;
      }
      return this.corSelecionada.estoque[tamanho] || 0;
    }

    // Troca a cor; sem o aviso de reposição, limpa o tamanho que ficou sem estoque.
    selecionarCor(cor) {
      this.corSelecionada = cor;
      if (this.tamanhoSelecionado && this.qtd(this.tamanhoSelecionado) <= 0 && !this.permiteAviso) {
        this.tamanhoSelecionado = null;
      }
      this.atualizar();
    }

    // Guarda o tamanho escolhido e refaz o link do WhatsApp.
    selecionarTamanho(tamanho) {
      this.tamanhoSelecionado = tamanho;
      this.atualizar();
    }

    // Estoque disponível (físico menos reservas) da cor e do tamanho escolhidos; vazio até escolher os dois.
    textoDisponivel() {
      if (!this.tamanhoSelecionado || !this.corSelecionada) {
        return '';
      }
      const total = this.qtd(this.tamanhoSelecionado);
      if (total <= 0) {
        return 'Indisponível';
      }
      return total + (total === 1 ? ' unidade disponível' : ' unidades disponíveis');
    }

    // Sem número configurado (Personalizar site, no painel) o link não abre e o visitante é avisado.
    consultar(evento) {
      if (!this.loja.whatsapp) {
        evento.preventDefault();
        this.avisar('WhatsApp indisponível no momento. Tente novamente mais tarde.', 'erro');
      }
    }

    // Só envia a variação escolhida na tela; se a personalização esconde cor ou tamanho, não há o que escolher e nada é enviado.
    // Quantidade acima do estoque ou produto indisponível voltam como 422 e a mensagem do servidor vai para o toast.
    adicionarAoCarrinho() {
      if (this.adicionando) {
        return;
      }
      if (!this.opcoes.cores || !this.opcoes.tamanhos) {
        this.avisar('Não é possível escolher cor e tamanho por aqui. Fale com a loja pelo WhatsApp.', 'aviso');
        return;
      }
      const idVariacao = this.idVariacaoSelecionada();
      if (!idVariacao) {
        this.avisar('Escolha a cor e o tamanho para adicionar ao carrinho.', 'aviso');
        return;
      }
      this.adicionando = true;
      this.carrinhoService.adicionar(idVariacao, 1)
        .then((itens) => {
          this.quantidadeCarrinho = this.carrinhoService.contar(itens);
          this.avisar('Produto adicionado ao carrinho.', 'sucesso');
        })
        .catch((resposta) => {
          // 422 (estoque, produto indisponível) é orientação ao comprador; falha técnica continua como erro
          const tipo = resposta && resposta.status === 422 ? 'aviso' : 'erro';
          this.avisar(this.api.mensagemErro(resposta), tipo);
        })
        .finally(() => {
          this.adicionando = false;
        });
    }

    // Id da variação da cor e do tamanho escolhidos, ou null se faltar escolha ou não houver disponível.
    idVariacaoSelecionada() {
      const cor = this.corSelecionada;
      const tamanho = this.tamanhoSelecionado;
      if (!cor || !tamanho || !cor.variacoes || this.qtd(tamanho) <= 0) {
        return null;
      }
      return cor.variacoes[tamanho] || null;
    }

    // ---- Avise-me quando chegar (E51): cor e tamanho escolhidos, sem disponível e com a variação cadastrada ----
    // Variação que nunca recebeu estoque não tem id e não permite o aviso (fica só "Indisponível").
    idVariacaoAviso() {
      const cor = this.corSelecionada;
      const tamanho = this.tamanhoSelecionado;
      if (!this.permiteAviso || !cor || !tamanho || this.qtd(tamanho) > 0 || !cor.variacoes) {
        return null;
      }
      return cor.variacoes[tamanho] || null;
    }

    // Mostra o botão "Avise-me quando chegar" para a variação escolhida.
    mostrarAviso() {
      return !!this.idVariacaoAviso();
    }

    // Cor e tamanho escolhidos, mas sem disponível.
    esgotadoSelecionado() {
      return !!this.tamanhoSelecionado && !!this.corSelecionada && this.qtd(this.tamanhoSelecionado) <= 0;
    }

    // O visitante já pediu o aviso desta variação nesta página.
    jaAvisado() {
      return !!this.avisados[this.idVariacaoAviso()];
    }

    // Texto do botão de aviso conforme o estado (enviando, já pedido ou livre).
    textoAviso() {
      if (this.avisando) {
        return 'Enviando…';
      }
      if (this.jaAvisado()) {
        return 'Você será avisado';
      }
      return 'Avise-me quando chegar';
    }

    // Visitante (401) vai para o login e volta aqui; e-mail não confirmado (403) e variação com disponível (422) mostram a mensagem do servidor.
    pedirAviso() {
      const idVariacao = this.idVariacaoAviso();
      if (!idVariacao || this.avisando) {
        return;
      }
      this.avisando = true;
      this.favoritoService.criarAviso(idVariacao)
        .then(() => {
          this.avisados[idVariacao] = true;
          this.avisar('Pronto! Avisaremos por e-mail quando este tamanho chegar.', 'sucesso');
        })
        .catch((resposta) => {
          if (resposta && resposta.status === 401) {
            const voltar = this.clienteService.voltarAtual(this.$window.location);
            this.$window.location.href = '/conta/entrar?voltar=' + encodeURIComponent(voltar);
            return;
          }
          const tipo = resposta && (resposta.status === 422 || resposta.status === 403) ? 'aviso' : 'erro';
          this.avisar(this.api.mensagemErro(resposta), tipo);
        })
        .finally(() => {
          this.avisando = false;
        });
    }

    // ---- Avaliações (E54): média e total vêm no produto; a lista é paginada (10) e só mostra texto interpolado ----
    // Estrelas cheias e vazias da média das avaliações do produto.
    estrelasMedia() {
      return this.avaliacaoService.estrelas(this.produto.avaliacaoMedia);
    }

    // Média das avaliações formatada para exibição.
    mediaTexto() {
      return this.avaliacaoService.formatarMedia(this.produto.avaliacaoMedia);
    }

    // O produto já tem avaliações aprovadas.
    temAvaliacoes() {
      return !!this.produto && this.produto.avaliacaoTotal > 0;
    }

    // Total de avaliações no singular ou plural ("1 avaliação", "3 avaliações").
    totalTexto() {
      const total = this.produto.avaliacaoTotal;
      return total + (total === 1 ? ' avaliação' : ' avaliações');
    }

    // Ainda há avaliações para carregar com "Ver mais".
    temMaisAvaliacoes() {
      return this.avaliacoes.length < this.avaliacoesTotal;
    }

    // Carrega a próxima página (a primeira ao abrir) e junta à lista; só uma chamada por vez.
    carregarAvaliacoes() {
      if (this.avaliacoesCarregando) {
        return;
      }
      this.avaliacoesCarregando = true;
      this.avaliacoesErro = false;
      this.avaliacaoService.listarPublicas(this.produto.id, this.avaliacoesPagina + 1)
        .then((resultado) => {
          this.avaliacoesPagina = resultado.meta.pagina;
          this.avaliacoesTotal = resultado.meta.total;
          this.avaliacoes = this.avaliacoes.concat(resultado.itens.map((a) => Object.assign({}, a, {
            estrelas: this.avaliacaoService.estrelas(a.nota),
            data: this.pedidoService.formatarData(a.criadoEm, true).slice(0, 10),
            dataResposta: this.pedidoService.formatarData(a.respondidoEm, true).slice(0, 10)
          })));
        })
        .catch(() => {
          this.avaliacoesErro = true;
        })
        .finally(() => {
          this.avaliacoesCarregando = false;
        });
    }

    // ---- E58: perguntas sobre o produto ----
    // Data da pergunta ou da resposta no formato dd/mm/aaaa.
    formatarDiaDuvida(texto) {
      return this.pedidoService.formatarData(texto, true).slice(0, 10);
    }

    // Ainda há perguntas publicadas para carregar com "Ver mais".
    temMaisDuvidas() {
      return this.duvidas.length < this.duvidasTotal;
    }

    // Próxima página das publicadas (a primeira ao abrir); só uma chamada por vez.
    carregarDuvidas() {
      if (this.duvidasCarregando) {
        return;
      }
      this.duvidasCarregando = true;
      this.duvidasErro = false;
      this.avaliacaoService.listarDuvidas(this.produto.id, this.duvidasPagina + 1)
        .then((resultado) => {
          this.duvidasPagina = resultado.meta.pagina;
          this.duvidasTotal = resultado.meta.total;
          this.duvidas = this.duvidas.concat(resultado.itens.map((d) => Object.assign({}, d, {
            data: this.formatarDiaDuvida(d.criadoEm),
            dataResposta: this.formatarDiaDuvida(d.respondidoEm)
          })));
        })
        .catch(() => {
          this.duvidasErro = true;
        })
        .finally(() => {
          this.duvidasCarregando = false;
        });
    }

    // Só o cliente logado (o visitante recebe 401 e vê "Entre para perguntar"): as dúvidas dele ainda sem resposta pública.
    carregarMinhasDuvidas() {
      this.avaliacaoService.minhasDuvidas(this.produto.id)
        .then((lista) => {
          this.logado = true;
          this.minhasDuvidas = lista.filter((d) => d.situacao === 1);
        })
        .catch(() => {
          this.logado = false;
          this.minhasDuvidas = [];
        });
    }

    // Endereço do login que volta para esta página depois de entrar.
    urlEntrar() {
      return '/conta/entrar?voltar=' + encodeURIComponent(this.clienteService.voltarAtual(this.$window.location));
    }

    // Envia a pergunta do cliente sobre o produto (mínimo de 5 caracteres); visitante vai para o login.
    perguntar() {
      const texto = (this.pergunta || '').trim();
      if (this.perguntando) {
        return;
      }
      if (texto.length < 5) {
        this.avisar('Escreva sua pergunta com pelo menos 5 caracteres.', 'aviso');
        return;
      }
      this.perguntando = true;
      this.avaliacaoService.perguntar(this.produto.id, texto)
        .then((duvida) => {
          this.minhasDuvidas = [duvida].concat(this.minhasDuvidas);
          this.pergunta = '';
          this.avisar('Pergunta enviada! A loja responde por aqui.', 'sucesso');
        })
        .catch((resposta) => {
          if (resposta && resposta.status === 401) {
            this.$window.location.href = this.urlEntrar();
            return;
          }
          const tipo = resposta && (resposta.status === 422 || resposta.status === 403) ? 'aviso' : 'erro';
          this.avisar(this.api.mensagemErro(resposta), tipo);
        })
        .finally(() => {
          this.perguntando = false;
        });
    }

    // O "N avaliações" perto do preço leva à seção.
    irParaAvaliacoes(evento) {
      evento.preventDefault();
      const secao = this.$window.document.getElementById('avaliacoes');
      if (secao) {
        secao.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    }

    // ---- Ampliar imagem: modal de tamanho fixo (contain), setas entre as imagens; Esc e o botão fecham ----
    // Abre a imagem ampliada e passa a escutar as setas do teclado.
    abrirZoom() {
      if (!this.produto || !this.produto.imagens.length) {
        return;
      }
      this.zoomAberto = true;
      this.$window.addEventListener('keydown', this.teclaZoom);
    }

    // Fecha a imagem ampliada e para de escutar o teclado.
    fecharZoom() {
      this.zoomAberto = false;
      this.$window.removeEventListener('keydown', this.teclaZoom);
    }

    // Seta esquerda ou direita passa a imagem ampliada para a anterior ou a próxima.
    teclaZoom(evento) {
      if (evento.key === 'ArrowLeft' || evento.key === 'ArrowRight') {
        const passo = evento.key === 'ArrowLeft' ? -1 : 1;
        this.$scope.$applyAsync(() => this.passarImagem(passo));
      }
    }

    // ---- Guia de tamanhos: texto puro da modelagem, em blocos (nunca vira HTML) ----
    // A modelagem do produto tem guia de medidas.
    temGuia() {
      return !!(this.produto && this.produto.modelagemGuia);
    }

    // Guia de medidas em blocos de texto (separados por linha em branco), guardados enquanto o guia não muda.
    blocosGuia() {
      if (!this.temGuia()) {
        return [];
      }
      if (this.guiaFonte !== this.produto.modelagemGuia) {
        this.guiaFonte = this.produto.modelagemGuia;
        this.guiaBlocos = this.produto.modelagemGuia.split(/\n\s*\n/).map((texto) => texto.trim()).filter((texto) => texto);
      }
      return this.guiaBlocos;
    }

    // ---- Relacionados: até 8 publicados com estoque; mesma categoria primeiro, depois mesma modelagem; some se não houver ----
    // Busca até 8 produtos com estoque: mesma categoria primeiro, depois a mesma modelagem.
    carregarRelacionados() {
      this.catalogoService.listar().then((lista) => {
        const atual = this.produto;
        const porCategoria = [];
        const porModelagem = [];
        lista.forEach((outro) => {
          if (outro.id === atual.id || this.catalogoService.estoqueTotal(outro) <= 0) {
            return;
          }
          if (atual.categoria && outro.categoria === atual.categoria) {
            porCategoria.push(outro);
          } else if (atual.modelagem && outro.modelagem === atual.modelagem) {
            porModelagem.push(outro);
          }
        });
        this.relacionados = porCategoria.concat(porModelagem).slice(0, 8);
      }).catch(angular.noop);
    }

    // ---- Compartilhar: navigator.share quando existe; senão copia o link ----
    // Endereço completo da página do produto, para compartilhar.
    urlCanonica() {
      return this.$window.location.origin + this.produto.caminho;
    }

    // Link do WhatsApp para compartilhar o produto (sem número, abre a escolha do contato).
    linkWhatsapp() {
      if (!this.produto) {
        return '#';
      }
      return 'https://wa.me/?text=' + encodeURIComponent(this.produto.nome + ' ' + this.urlCanonica());
    }

    // Compartilha o link pelo navegador; sem suporte, copia o link e avisa por toast.
    compartilhar() {
      const url = this.urlCanonica();
      const navegador = this.$window.navigator;
      if (navegador.share) {
        navegador.share({ title: this.produto.nome, url: url }).catch(angular.noop);
        return;
      }
      this.pedidoService.copiar(url)
        .then(() => this.avisar('Link copiado.', 'sucesso'))
        .catch(() => this.avisar('Não foi possível copiar o link.', 'erro'));
    }

    // ---- Calcular frete: uma unidade da variação escolhida, CEP lembrado (mesma chave do carrinho); não mexe no carrinho ----
    // CEP lembrado no localStorage, ou null se não houver ou o armazenamento falhar.
    lerCep() {
      try {
        const cep = this.$window.localStorage.getItem(CHAVE_CEP);
        return /^\d{8}$/.test(cep || '') ? cep : null;
      } catch (erro) {
        return null;
      }
    }

    // Lembra o CEP no localStorage; se falhar, só não lembra.
    guardarCep(cep) {
      try {
        this.$window.localStorage.setItem(CHAVE_CEP, cep);
      } catch (erro) {
        // Sem localStorage: o CEP só não é lembrado.
      }
    }

    // Cota o frete de uma unidade da variação escolhida para o CEP digitado, sem mexer no carrinho.
    calcularFrete() {
      if (this.cotando) {
        return;
      }
      const idVariacao = this.idVariacaoSelecionada();
      if (!idVariacao) {
        this.avisar('Escolha a cor e o tamanho para calcular o frete.', 'aviso');
        return;
      }
      if (!this.cep || this.cep.length !== 8) {
        this.avisar('Informe um CEP válido, com 8 números.', 'erro');
        return;
      }
      this.cotando = true;
      this.freteService.cotarProduto(idVariacao, this.cep)
        .then((resultado) => {
          this.opcoesFrete = resultado.opcoes;
          this.consultouFrete = true;
          this.guardarCep(this.cep);
          if (resultado.aviso) {
            this.avisar(resultado.aviso + (resultado.opcoes.length ? ' A retirada na loja continua disponível.' : ''), 'erro');
          }
        })
        .catch((resposta) => {
          this.opcoesFrete = [];
          this.consultouFrete = false;
          this.avisar(this.api.mensagemErro(resposta), 'erro');
        })
        .finally(() => {
          this.cotando = false;
        });
    }

    // Texto do prazo de entrega em dias úteis.
    rotuloPrazo(prazo) {
      return this.freteService.rotuloPrazo(prazo);
    }

    // Refaz o link do WhatsApp com a mensagem do produto, cor e tamanho escolhidos.
    atualizar() {
      if (!this.produto) {
        return;
      }
      const cor = this.corSelecionada;
      let nomeCor = null;
      if (cor && this.opcoes.cores) {
        nomeCor = cor.nome;
      }
      let tamanho = null;
      if (this.tamanhoSelecionado && this.opcoes.tamanhos) {
        tamanho = this.tamanhoSelecionado;
      }
      const mensagem = this.lojaService.montarMensagemProduto(this.opcoes.mensagemProduto, {
        produto: this.produto.nome,
        cor: nomeCor,
        tamanho: tamanho,
        modelagem: this.produto.modelagem
      });
      this.link = 'https://wa.me/' + this.loja.whatsapp + '?text=' + encodeURIComponent(mensagem);
    }

  }

  angular
    .module('luci.produto-pagina')
    .controller('ProdutoPaginaController', ProdutoPaginaController);
})();
