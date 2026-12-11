(() => {
  'use strict';

  // <app-secao-funcionalidades ativa="secao === 'funcionalidades'" on-aviso="fn(texto, tipo)" on-confirmar="fn(confirmacao)" on-alterar="fn()">:
  // seção com estado e carga próprios (F03.2, só o Dono). Um card por grupo com o interruptor de cada funcionalidade; desligar passa
  // pela confirmação do container, ligar grava direto. Depois de salvar, on-alterar avisa o painel (recarrega usuario.funcionalidades).
  angular
    .module('luci.secao-funcionalidades', ['luci.core'])
    .component('appSecaoFuncionalidades', {
      templateUrl: '/public/components/secao-funcionalidades/secao-funcionalidades.html',
      bindings: {
        ativa: '<',
        onAviso: '&',
        onConfirmar: '&',
        onAlterar: '&'
      },
      controller: 'SecaoFuncionalidadesController'
    });

  class SecaoFuncionalidadesController {

    // Dependências injetadas no controller.
    static get $inject() {
      return ['$q', 'ApiService', 'PainelService'];
    }

    // Guarda as dependências e começa com a lista vazia.
    constructor($q, ApiService, PainelService) {
      this.$q = $q;
      this.api = ApiService;
      this.painelService = PainelService;
      this.lista = [];
      this.grupos = [];
      this.carregando = false;
      this.gravando = null;
    }

    // Recarrega a lista ao abrir a seção.
    $onChanges(mudancas) {
      if (mudancas.ativa && this.ativa) {
        this.carregar();
      }
    }

    // Carrega a lista de funcionalidades com o estado de cada uma.
    carregar() {
      this.carregando = true;
      return this.painelService.listarFuncionalidades()
        .then((lista) => this.definirLista(lista))
        .catch((resposta) => this.avisarErro(resposta))
        .finally(() => {
          this.carregando = false;
        });
    }

    // A lista é sempre substituída por uma nova; os grupos seguem a ordem em que aparecem na lista.
    definirLista(lista) {
      this.lista = lista || [];
      const grupos = [];
      this.lista.forEach((item) => {
        let grupo = grupos.find((g) => g.nome === item.grupo);
        if (!grupo) {
          grupo = { nome: item.grupo, itens: [] };
          grupos.push(grupo);
        }
        grupo.itens.push(item);
      });
      this.grupos = grupos;
    }

    // Nome da funcionalidade pela chave (a própria chave se não achar).
    nomeDe(chave) {
      const item = this.lista.find((f) => f.chave === chave);
      return item ? item.nome : chave;
    }

    // Ligada na linha, mas desligada por depender de outra que está desligada.
    dependenciaDesligada(item) {
      if (!item.ativo || item.efetiva) {
        return null;
      }
      const chave = (item.dependeDe || []).find((c) => {
        const dependencia = this.lista.find((f) => f.chave === c);
        return dependencia && !dependencia.efetiva;
      });
      return chave ? this.nomeDe(chave) : null;
    }

    // Os interruptores ficam desabilitados enquanto carrega ou grava.
    isDesabilitado() {
      return !!this.gravando || this.carregando;
    }

    // O interruptor usa getterSetter: só a lista devolvida pelo servidor muda o estado dele (cancelar ou falhar o mantém como estava).
    estado(item) {
      return (valor) => {
        if (valor !== undefined) {
          this.alternar(item, valor);
        }
        return item.ativo;
      };
    }

    // Ligar grava direto; desligar pede a confirmação do container antes de gravar.
    alternar(item, novo) {
      if (this.gravando || novo === item.ativo) {
        return;
      }
      if (novo) {
        this.gravar(item, true);
        return;
      }
      this.onConfirmar({
        confirmacao: {
          titulo: 'Desligar ' + item.nome + '?',
          mensagem: 'Desligar "' + item.nome + '" esconde a funcionalidade de toda a loja e do painel.',
          detalhe: this.detalheDesligar(item),
          executar: () => this.gravar(item, false)
        }
      });
    }

    // Texto da confirmação: o que some junto com a funcionalidade e que nenhum dado é apagado.
    detalheDesligar(item) {
      const itens = (item.afeta || []).map((chave) => this.nomeDe(chave)).concat(item.partes || []);
      const base = 'Nenhum dado é apagado: ao religar, tudo volta. ';
      if (itens.length === 0) {
        return base;
      }
      return base + 'Some junto: ' + itens.join('; ') + '.';
    }

    // Sucesso troca a lista pela resposta; no erro o toast avisa e o interruptor volta ao que era.
    gravar(item, ativo) {
      this.gravando = item.chave;
      return this.painelService.salvarFuncionalidade(item.chave, ativo)
        .then((lista) => {
          this.definirLista(lista);
          this.onAviso({ texto: ativo ? 'Funcionalidade ligada.' : 'Funcionalidade desligada.', tipo: 'sucesso' });
          const atual = this.lista.find((f) => f.chave === item.chave);
          const dependencia = atual && ativo ? this.dependenciaDesligada(atual) : null;
          if (dependencia) {
            this.onAviso({ texto: item.nome + ' só volta a valer quando "' + dependencia + '" for ligada.', tipo: 'aviso' });
          }
          this.onAlterar();
        })
        .catch((resposta) => {
          this.onAviso({ texto: this.mensagem(resposta), tipo: 'erro' });
          return this.$q.reject(resposta);
        })
        .finally(() => {
          this.gravando = null;
        });
    }

    // 422: a mensagem da regra vem em error.details.ativo.
    mensagem(resposta) {
      const detalhes = resposta && resposta.data && resposta.data.error && resposta.data.error.details;
      if (detalhes && detalhes.ativo) {
        return detalhes.ativo;
      }
      return this.api.mensagemErro(resposta);
    }

    // Mostra o erro no toast, menos o 401 (a sessão expirada já leva ao login).
    avisarErro(resposta) {
      if (!resposta || resposta.status !== 401) {
        this.onAviso({ texto: this.mensagem(resposta), tipo: 'erro' });
      }
    }

  }

  angular
    .module('luci.secao-funcionalidades')
    .controller('SecaoFuncionalidadesController', SecaoFuncionalidadesController);
})();
