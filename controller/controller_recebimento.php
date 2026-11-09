<?php

namespace Controller;

use Model\ModelAuditoria;
use Model\ModelRecebimento;
use Persistencia\PersistenciaConta;
use Persistencia\PersistenciaRecebimento;
use Utils\Validate;

/**
 * Meios de pagamento do checkout: a lista pública só com os disponíveis (id, tipo e nome) e o CRUD do painel. O PIX
 * manual só pode ser ativado com uma conta bancária ativa.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ControllerRecebimento extends ControllerPadrao {

    /**
     * GET público: os meios que o cliente pode escolher agora, só com id, tipo e nome (os dados bancários saem só no pedido).
     * Só o checkout chama esta rota ao abrir: é ali que os pedidos vencidos expiram (ControllerPedido::expirarVencidos), com os
     * e-mails enviados depois da resposta.
     */
    public function disponiveis() {
        $controllerPedido = new ControllerPedido();
        $controllerPedido->expirarVencidos();
        $persistencia = new PersistenciaRecebimento();
        $recebimentos = $persistencia->getDisponiveis();
        if ($recebimentos === null) {
            $this->responderErroInterno();
        } else {
            foreach ($recebimentos as $recebimento) {
                $recebimento->setResumido(true);
            }
            $this->responderSucesso($recebimentos);
        }
        $controllerPedido->enviarNotificacoes();
    }

    /**
     * GET do painel: todos, inclusive os desativados.
     */
    public function listar() {
        $persistencia = new PersistenciaRecebimento();
        $recebimentos = $persistencia->getAllModels();
        if ($recebimentos === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($recebimentos);
    }

    /**
     * POST: id?, tipo (1 PIX manual), nome, instrucoes?, ordem (0 a 99), ativo e id_conta (obrigatório para ativar o PIX
     * manual, e a conta precisa estar ativa).
     */
    public function salvar() {
        $id = $this->getInteiro("id");
        $persistencia = new PersistenciaRecebimento();
        $recebimento = new ModelRecebimento();
        if ($id !== null) {
            $recebimento = $persistencia->getById($id);
            if ($recebimento === null && $persistencia->isErro()) {
                $this->responderErroInterno();
                return;
            }
            if ($recebimento === null) {
                $this->responderNaoEncontrado("Meio de pagamento não encontrado.");
                return;
            }
        }

        $validate = new Validate();
        $tipo = $this->getInteiro("tipo");
        $nome = $this->getTexto("nome");
        $instrucoes = $this->getTexto("instrucoes");
        $ordem = $this->getInteiro("ordem");
        if ($ordem === null) {
            $ordem = 0;
        }
        $ativo = $this->getBooleano("ativo") === true;
        $idConta = $this->getInteiro("id_conta");

        if (!ModelRecebimento::isTipoValido($tipo)) {
            $validate->addError("tipo", "Escolha o tipo do meio de pagamento.");
        }
        $validate->required("nome", $nome)->max("nome", $nome, ModelRecebimento::TAMANHO_NOME);
        $validate->max("instrucoes", $instrucoes, ModelRecebimento::TAMANHO_INSTRUCOES);
        if ($ordem < 0 || $ordem > ModelRecebimento::ORDEM_MAXIMA) {
            $validate->addError("ordem", "Informe a ordem de 0 a " . ModelRecebimento::ORDEM_MAXIMA . ".");
        }

        $conta = null;
        if ($idConta !== null) {
            $persistenciaConta = new PersistenciaConta();
            $conta = $persistenciaConta->getById($idConta);
            if ($conta === null && $persistenciaConta->isErro()) {
                $this->responderErroInterno();
                return;
            }
            if ($conta === null) {
                $validate->addError("id_conta", "Escolha uma conta cadastrada.");
            }
        }
        if ($ativo && $tipo === ModelRecebimento::TIPO_PIX_MANUAL && ($conta === null || !$conta->isAtivo())) {
            $validate->addError("id_conta", "Para ativar o PIX, escolha uma conta bancária ativa.");
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $antes = $recebimento->getRecorteAuditoria();
        $recebimento->setTipo($tipo);
        $recebimento->setNome($nome);
        $recebimento->setInstrucoes($instrucoes);
        $recebimento->setOrdem($ordem);
        $recebimento->setIdConta($idConta);
        $recebimento->setAtivo(0);
        if ($ativo) {
            $recebimento->setAtivo(1);
        }

        $gravou = $this->emTransacao(function () use ($persistencia, $recebimento, $id, $antes) {
            if ($id === null) {
                return $persistencia->insere($recebimento) !== null
                    && $this->auditar(ModelAuditoria::RECEBIMENTO_SALVAR, ModelAuditoria::ENTIDADE_RECEBIMENTO, $recebimento->getId(), null, $recebimento->getRecorteAuditoria());
            }
            return $persistencia->altera($recebimento)
                && $this->auditarAlteracao(ModelAuditoria::RECEBIMENTO_SALVAR, ModelAuditoria::ENTIDADE_RECEBIMENTO, $recebimento->getId(), $antes, $recebimento->getRecorteAuditoria());
        });
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        if ($id === null) {
            $this->responderCriado($recebimento);
            return;
        }
        $this->responderSucesso($recebimento);
    }

    /**
     * POST: id. Os pedidos feitos com ele guardam a fotografia e ficam com o id NULL.
     */
    public function remover() {
        $id = $this->getInteiro("id");
        if ($id === null) {
            $validate = new Validate();
            $validate->addError("id", "Informe o meio de pagamento a excluir.");
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaRecebimento();
        $recebimento = $persistencia->getById($id);
        if ($recebimento === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($recebimento === null) {
            $this->responderNaoEncontrado("Meio de pagamento não encontrado.");
            return;
        }
        $antes = $recebimento->getRecorteAuditoria();
        $gravou = $this->emTransacao(function () use ($persistencia, $recebimento, $antes) {
            return $persistencia->delete($recebimento)
                && $this->auditar(ModelAuditoria::RECEBIMENTO_REMOVER, ModelAuditoria::ENTIDADE_RECEBIMENTO, $recebimento->getId(), $antes, null);
        });
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSemConteudo();
    }

}
