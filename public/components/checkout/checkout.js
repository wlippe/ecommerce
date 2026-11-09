(() => {
  'use strict';

  // <app-checkout>: tela /checkout (cliente logado). Guarda o estado das etapas (dados, entrega, pagamento e revisão), o
  // sacola (sempre o do servidor), a cotação do frete, a chave de idempotência da tentativa e o toast. Os filhos só exibem
  // e emitem as mudanças; o servidor confere tudo de novo ao criar o pedido.
  const ETAPAS = [
    { id: 1, rotulo: 'Dados', titulo: 'Seus dados' },
    { id: 2, rotulo: 'Entrega', titulo: 'Entrega' },
    { id: 3, rotulo: 'Pagamento', titulo: 'Forma de pagamento' },
    { id: 4, rotulo: 'Revisão', titulo: 'Revise e finalize' }
  ];
  // Campo do erro 422 do servidor => etapa em que ele é corrigido.
  const ETAPA_DO_CAMPO = {
    nome: 1, email: 1, telefone: 1, cpf: 1,
    cep: 2, logradouro: 2, numero: 2, complemento: 2, bairro: 2, cidade: 2, uf: 2, frete: 2,
    recebimento: 3,
    aceite: 4
  };
  const CHAVE_CEP = 'luci.sacola.cep';
  const DDI = '55';
  const ROTA_SACOLA = '/sacola';
  const ROTA_ENTRAR = '/conta/entrar?voltar=' + encodeURIComponent('/checkout');
  const MENSAGEM_SEM_PAGAMENTO = 'Pagamento indisponível no momento.';
  // O aceite depende das páginas de termos e de privacidade que estão ativas (a meta "loja" traz os slugs visíveis).
  const MENSAGENS_ACEITE = {
    ambos: 'Aceite os termos de uso e a política de privacidade para finalizar a compra.',
    termos: 'Aceite os termos de uso para finalizar a compra.',
    privacidade: 'Aceite a política de privacidade para finalizar a compra.'
  };
  const MENSAGEM_REDE = 'Não foi possível falar com a loja. Confira sua conexão e tente de novo.';

  angular
    .module('luci.checkout', ['luci.core', 'luci.navbar', 'luci.footer', 'luci.toast', 'luci.checkout-dados', 'luci.checkout-entrega',
      'luci.checkout-pagamento', 'luci.checkout-revisao'])
    .component('appCheckout', {
      templateUrl: '/public/components/checkout/checkout.html',
      controller: 'CheckoutController'
    });

  class CheckoutController {

    static get $inject() {
      return ['$q', '$window', 'ApiService', 'SacolaService', 'ClienteService', 'FreteService', 'PagamentoService', 'PedidoService', 'LOJA'];
    }

    constructor($q, $window, ApiService, SacolaService, ClienteService, FreteService, PagamentoService, PedidoService, LOJA) {
      this.loja = LOJA;
      this.$q = $q;
      this.$window = $window;
      this.api = ApiService;
      this.sacolaService = SacolaService;
      this.clienteService = ClienteService;
      this.freteService = FreteService;
      this.pagamentoService = PagamentoService;
      this.pedidoService = PedidoService;

      this.etapas = ETAPAS;
      this.etapa = 1;
      this.carregando = true;
      this.cliente = null;
      this.itens = [];
      this.quantidade = 0;
      this.subtotal = 0;
      this.subtotalNormal = 0;
      this.descontos = 0;
      this.total = 0;
      // Dados do comprador (telefone com o DDI da máscara) e endereço de entrega.
      this.dados = { nome: '', email: '', telefone: DDI, cpf: null };
      this.endereco = { cep: null, logradouro: '', numero: '', complemento: '', bairro: '', cidade: '', uf: '' };
      // Cotação: opções do CEP cotado (cepCotado), a escolhida (freteCodigo) e o objeto dela (frete).
      this.opcoes = [];
      this.cepCotado = null;
      this.freteCodigo = null;
      this.frete = null;
      this.recalcular = false;
      this.buscando = false;
      this.cotando = false;
      this.recebimentos = [];
      this.recebimentoId = null;
      this.recebimento = null;
      // Chave de idempotência da tentativa e a assinatura (sacola + dados) para a qual ela foi gerada.
      this.chave = null;
      this.assinaturaChave = null;
      this.enviando = false;
      this.reenviando = false;
      this.aceite = false;
      this.notificacao = null;
    }

    $onInit() {
      this.$q.all([
        this.clienteService.atual(),
        this.sacolaService.listar(),
        this.pagamentoService.disponiveis().catch((resposta) => {
          this.avisar(this.api.mensagemErro(resposta), 'erro');
          return [];
        })
      ]).then((respostas) => {
        const cliente = respostas[0];
        const itens = respostas[1];
        if (!itens.length) {
          this.$window.location.replace(ROTA_SACOLA);
          return;
        }
        if (itens.some((item) => !item.disponivel)) {
          this.$window.location.replace(ROTA_SACOLA + '?aviso=indisponivel');
          return;
        }
        this.cliente = cliente;
        this.dados = Object.assign({}, this.dados, { nome: cliente.nome || '', email: cliente.email || '' });
        this.definirItens(itens);
        this.definirRecebimentos(respostas[2]);
        this.carregando = false;
        this.usarCepDaSacola();
      }).catch((resposta) => {
        if (resposta && resposta.status === 401) {
          this.$window.location.replace(ROTA_ENTRAR);
          return;
        }
        this.carregando = false;
        this.avisar(this.api.mensagemErro(resposta), 'erro');
      });
    }

    definirItens(itens) {
      this.itens = itens;
      this.quantidade = this.sacolaService.contar(itens);
      this.subtotal = this.sacolaService.somar(itens, 'subtotal');
      this.subtotalNormal = this.sacolaService.somar(itens, 'subtotalNormal');
      this.descontos = this.sacolaService.somar(itens, 'economia');
      this.calcularTotal();
    }

    // Um meio só já vem escolhido; o escolhido que saiu da lista é desmarcado.
    definirRecebimentos(lista) {
      this.recebimentos = lista;
      let id = this.recebimentoId;
      if (!lista.some((r) => r.id === id)) {
        id = lista.length === 1 ? lista[0].id : null;
      }
      this.escolherRecebimento(id);
    }

    calcularTotal() {
      this.total = this.freteService.somar([this.subtotal, this.frete ? this.frete.valor : 0]);
    }

    // O CEP calculado na sacola (localStorage) já preenche o endereço e a cotação.
    usarCepDaSacola() {
      let cep = null;
      try {
        cep = this.$window.localStorage.getItem(CHAVE_CEP);
      } catch (erro) {
        cep = null;
      }
      if (!/^\d{8}$/.test(cep || '')) {
        return;
      }
      this.endereco = Object.assign({}, this.endereco, { cep: cep });
      this.buscarCep();
      this.calcularFrete();
    }

    // tipo: 'sucesso' ou 'erro' (cor do toast).
    avisar(texto, tipo) {
      this.notificacao = { tipo: tipo || 'erro', texto: texto };
    }

    reenviar() {
      this.reenviando = true;
      this.clienteService.reenviarVerificacao()
        .then(() => this.avisar('Enviamos um novo link de confirmação para o seu e-mail.', 'sucesso'))
        .catch((resposta) => this.avisar(this.api.mensagemErro(resposta), 'erro'))
        .finally(() => {
          this.reenviando = false;
        });
    }

    alterarDados(dados) {
      this.dados = dados;
    }

    // Mensagem do aceite exigido; vazia se nem termos nem privacidade estão ativos (sem checkbox e sem exigência).
    mensagemAceite() {
      const termos = this.loja.paginas.indexOf('termos') > -1;
      const privacidade = this.loja.paginas.indexOf('privacidade') > -1;
      if (termos && privacidade) {
        return MENSAGENS_ACEITE.ambos;
      }
      if (termos) {
        return MENSAGENS_ACEITE.termos;
      }
      if (privacidade) {
        return MENSAGENS_ACEITE.privacidade;
      }
      return '';
    }

    alterarAceite(aceite) {
      this.aceite = aceite === true;
    }

    // CEP diferente do cotado invalida as opções de frete.
    alterarEndereco(endereco) {
      this.endereco = endereco;
      if (this.opcoes.length && endereco.cep !== this.cepCotado) {
        this.definirOpcoes([], null);
        this.recalcular = true;
      }
    }

    buscarCep() {
      const cep = this.endereco.cep;
      if (!cep || cep.length !== 8) {
        this.avisar('Informe um CEP válido, com 8 números.', 'erro');
        return;
      }
      this.buscando = true;
      this.freteService.buscarCep(cep)
        .then((achado) => {
          if (this.endereco.cep !== cep) {
            return;
          }
          this.endereco = Object.assign({}, this.endereco, {
            logradouro: achado.logradouro || this.endereco.logradouro,
            bairro: achado.bairro || this.endereco.bairro,
            cidade: achado.cidade || this.endereco.cidade,
            uf: achado.uf || this.endereco.uf
          });
        })
        .catch((resposta) => this.avisar(this.api.mensagemErro(resposta), 'erro'))
        .finally(() => {
          this.buscando = false;
        });
    }

    calcularFrete() {
      const cep = this.endereco.cep;
      if (this.cotando) {
        return;
      }
      if (!cep || cep.length !== 8) {
        this.avisar('Informe um CEP válido, com 8 números.', 'erro');
        return;
      }
      this.cotando = true;
      this.freteService.cotar(cep)
        .then((resultado) => {
          this.definirOpcoes(resultado.opcoes, cep);
          try {
            this.$window.localStorage.setItem(CHAVE_CEP, cep);
          } catch (erro) {
            // Sem localStorage o CEP só não fica lembrado.
          }
          if (resultado.aviso) {
            this.avisar(resultado.aviso + (this.opcoes.length ? ' A retirada na loja continua disponível.' : ''), 'erro');
          } else if (!this.opcoes.length) {
            this.avisar('Nenhuma opção de entrega para este CEP.', 'erro');
          }
        })
        .catch((resposta) => {
          this.definirOpcoes([], null);
          this.avisar(this.api.mensagemErro(resposta), 'erro');
        })
        .finally(() => {
          this.cotando = false;
        });
    }

    definirOpcoes(opcoes, cep) {
      this.opcoes = opcoes;
      this.cepCotado = cep;
      this.recalcular = false;
      this.escolherFrete(null);
    }

    escolherFrete(codigo) {
      this.freteCodigo = codigo;
      this.frete = this.opcoes.find((opcao) => opcao.codigo === codigo) || null;
      this.calcularTotal();
    }

    escolherRecebimento(id) {
      this.recebimentoId = id;
      this.recebimento = this.recebimentos.find((r) => r.id === id) || null;
    }

    // Etapas já passadas podem ser revistas; para frente só pelo Continuar (que valida).
    irPara(etapa) {
      if (etapa < this.etapa) {
        this.etapa = etapa;
        this.rolarParaTopo();
      }
    }

    voltar() {
      this.irPara(this.etapa - 1);
    }

    continuar() {
      const erro = this.validarEtapa(this.etapa);
      if (erro) {
        this.avisar(erro, 'erro');
        return;
      }
      this.etapa = Math.min(this.etapa + 1, ETAPAS.length);
      this.rolarParaTopo();
    }

    rolarParaTopo() {
      this.$window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    // Confere o básico de cada etapa antes de avançar; o servidor valida tudo de novo.
    validarEtapa(etapa) {
      if (etapa === 1) {
        const dados = this.dados;
        const telefone = this.pedidoService.telefoneSemDdi(dados.telefone);
        if (!(dados.nome || '').trim()) {
          return 'Informe seu nome.';
        }
        if (!/^\d{10,11}$/.test(telefone) || String(dados.telefone || '').indexOf(DDI) !== 0) {
          return 'Informe o telefone com DDI 55 e DDD, ex.: +55 (47) 99999-9999.';
        }
        if (!dados.cpf || dados.cpf.length !== 11) {
          return 'Informe o CPF com 11 números.';
        }
      }
      if (etapa === 2) {
        if (!this.frete) {
          return this.opcoes.length ? 'Escolha a forma de entrega.' : 'Calcule o frete para escolher a entrega.';
        }
        if (!this.frete.retirada) {
          const e = this.endereco;
          if (e.cep !== this.cepCotado) {
            return 'O CEP mudou. Calcule o frete de novo.';
          }
          if (!(e.logradouro || '').trim() || !(e.numero || '').trim() || !(e.bairro || '').trim() || !(e.cidade || '').trim() || !e.uf) {
            return 'Preencha o endereço de entrega: rua, número, bairro, cidade e UF.';
          }
        }
      }
      if (etapa === 3) {
        if (!this.recebimentos.length) {
          return MENSAGEM_SEM_PAGAMENTO;
        }
        if (!this.recebimento) {
          return 'Escolha a forma de pagamento.';
        }
      }
      return null;
    }

    montarPedido() {
      const dados = {
        nome: this.dados.nome,
        email: this.dados.email,
        telefone: this.pedidoService.telefoneSemDdi(this.dados.telefone),
        cpf: this.dados.cpf,
        recebimento: this.recebimentoId,
        frete: this.freteCodigo,
        aceite: this.aceite ? 1 : 0
      };
      if (this.frete && !this.frete.retirada) {
        ['cep', 'logradouro', 'numero', 'complemento', 'bairro', 'cidade', 'uf'].forEach((campo) => {
          dados[campo] = this.endereco[campo] || null;
        });
      }
      return dados;
    }

    // A mesma tentativa (mesma sacola e mesmos dados) reaproveita a chave: repetir o envio devolve o mesmo pedido.
    chaveDaTentativa(dados) {
      const assinatura = JSON.stringify([dados, this.itens.map((item) => [item.idVariacao, item.quantidade, item.preco])]);
      if (!this.chave || assinatura !== this.assinaturaChave) {
        this.chave = this.pedidoService.gerarChave();
        this.assinaturaChave = assinatura;
      }
      return this.chave;
    }

    finalizar() {
      if (this.enviando) {
        return;
      }
      if (!this.cliente || !this.cliente.verificado) {
        this.avisar('Confirme seu e-mail para finalizar a compra.', 'erro');
        return;
      }
      for (let etapa = 1; etapa < ETAPAS.length; etapa++) {
        const erro = this.validarEtapa(etapa);
        if (erro) {
          this.etapa = etapa;
          this.avisar(erro, 'erro');
          return;
        }
      }
      const mensagemAceite = this.mensagemAceite();
      if (mensagemAceite && !this.aceite) {
        this.avisar(mensagemAceite, 'erro');
        return;
      }
      const dados = this.montarPedido();
      dados.chave = this.chaveDaTentativa(dados);
      this.enviando = true;
      this.pedidoService.criar(dados)
        .then((pedido) => {
          // Continua "Finalizando…" até a página do pedido abrir.
          this.$window.location.href = '/conta/pedido?id=' + encodeURIComponent(pedido.id) + '&criado=1';
        })
        .catch((resposta) => {
          this.enviando = false;
          this.tratarErro(resposta);
        });
    }

    // 422 leva à etapa do primeiro campo com erro; item sem estoque ou sacola vazia voltam à sacola.
    tratarErro(resposta) {
      const status = resposta ? resposta.status : 0;
      if (status === 401) {
        this.$window.location.href = ROTA_ENTRAR;
        return;
      }
      if (status <= 0) {
        this.avisar(MENSAGEM_REDE, 'erro');
        return;
      }
      const erro = resposta.data && resposta.data.error;
      const campos = erro && erro.details ? Object.keys(erro.details) : [];
      if (campos.some((campo) => campo === 'sacola' || campo.indexOf('item-') === 0)) {
        this.$window.location.href = ROTA_SACOLA + '?aviso=indisponivel';
        return;
      }
      if (campos.indexOf('chave') > -1) {
        this.chave = null;
      }
      if (campos.indexOf('frete') > -1) {
        this.definirOpcoes([], null);
        this.recalcular = true;
      }
      if (campos.indexOf('recebimento') > -1) {
        this.pagamentoService.disponiveis().then((lista) => this.definirRecebimentos(lista)).catch(angular.noop);
      }
      const etapas = campos.map((campo) => ETAPA_DO_CAMPO[campo]).filter((etapa) => etapa);
      if (etapas.length) {
        this.etapa = Math.min.apply(null, etapas);
        this.rolarParaTopo();
      }
      this.avisar(this.api.mensagemErro(resposta), 'erro');
    }

  }

  angular
    .module('luci.checkout')
    .controller('CheckoutController', CheckoutController);
})();
