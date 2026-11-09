<?php

namespace Controller;

use Model\ModelAuditoria;
use Model\ModelConta;
use Persistencia\PersistenciaConta;
use Utils\HttpStatus;
use Utils\Sanitizacao;
use Utils\Validate;

/**
 * API do painel para as contas bancárias da loja (PIX manual): listar, salvar (sem id cadastra; com id altera o próprio
 * registro) e remover (409 se algum meio de pagamento usa a conta). A conta ligada a um meio ativo não pode ser desativada.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ControllerConta extends ControllerPadrao {

    /**
     * GET: todas as contas, inclusive as desativadas.
     */
    public function listar() {
        $persistencia = new PersistenciaConta();
        $contas = $persistencia->getAllModels();
        if ($contas === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($contas);
    }

    /**
     * POST: id?, titular, documento (CPF ou CNPJ), banco, agencia?, numero?, tipo_chave (1 a 5), chave e ativo.
     */
    public function salvar() {
        $id = $this->getInteiro("id");
        $persistencia = new PersistenciaConta();
        $conta = new ModelConta();
        if ($id !== null) {
            $conta = $persistencia->getById($id);
            if ($conta === null && $persistencia->isErro()) {
                $this->responderErroInterno();
                return;
            }
            if ($conta === null) {
                $this->responderNaoEncontrado("Conta não encontrada.");
                return;
            }
        }

        $validate = new Validate();
        $titular = $this->getTexto("titular");
        $documento = Sanitizacao::digitos($this->getRequest()->getParametro("documento"));
        $banco = $this->getTexto("banco");
        $agencia = $this->getTexto("agencia");
        $numero = $this->getTexto("numero");
        $tipoChave = $this->getInteiro("tipo_chave");
        $ativo = $this->getBooleano("ativo") === true;

        $validate->required("titular", $titular)->max("titular", $titular, ModelConta::TAMANHO_TITULAR);
        $validate->required("documento", $documento)->documento("documento", $documento);
        $validate->required("banco", $banco)->max("banco", $banco, ModelConta::TAMANHO_BANCO);
        if ($agencia !== null && !ModelConta::isCodigoBancarioValido($agencia, ModelConta::TAMANHO_AGENCIA)) {
            $validate->addError("agencia", "Informe a agência só com números (e o dígito, se houver), até " . ModelConta::TAMANHO_AGENCIA . " caracteres.");
        }
        if ($numero !== null && !ModelConta::isCodigoBancarioValido($numero, ModelConta::TAMANHO_NUMERO)) {
            $validate->addError("numero", "Informe o número da conta só com números e o dígito (ex.: 12345-6), até " . ModelConta::TAMANHO_NUMERO . " caracteres.");
        }
        $chave = $this->lerChave($tipoChave, $validate);

        // Desativar a conta de um meio de pagamento ativo deixaria o checkout sem os dados do PIX.
        if ($id !== null && !$ativo && $conta->isAtivo()) {
            $emUso = $persistencia->contarRecebimentos($id, true);
            if ($emUso === null) {
                $this->responderErroInterno();
                return;
            }
            if ($emUso > 0) {
                $validate->addError("ativo", "Esta conta recebe um meio de pagamento ativo. Desative o meio de pagamento antes.");
            }
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $antes = $conta->getRecorteAuditoria();
        $conta->setTitular($titular);
        $conta->setDocumento($documento);
        $conta->setBanco($banco);
        $conta->setAgencia($agencia);
        $conta->setNumero($numero);
        $conta->setTipoChave($tipoChave);
        $conta->setChave($chave);
        $conta->setAtivo(0);
        if ($ativo) {
            $conta->setAtivo(1);
        }

        $gravou = $this->emTransacao(function () use ($persistencia, $conta, $id, $antes) {
            if ($id === null) {
                return $persistencia->insere($conta) !== null
                    && $this->auditar(ModelAuditoria::CONTA_SALVAR, ModelAuditoria::ENTIDADE_CONTA, $conta->getId(), null, $conta->getRecorteAuditoria());
            }
            return $persistencia->altera($conta)
                && $this->auditarAlteracao(ModelAuditoria::CONTA_SALVAR, ModelAuditoria::ENTIDADE_CONTA, $conta->getId(), $antes, $conta->getRecorteAuditoria());
        });
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        if ($id === null) {
            $this->responderCriado($conta);
            return;
        }
        $this->responderSucesso($conta);
    }

    /**
     * POST: id. Conta usada por algum meio de pagamento (ativo ou não) responde 409.
     */
    public function remover() {
        $id = $this->getInteiro("id");
        if ($id === null) {
            $validate = new Validate();
            $validate->addError("id", "Informe a conta a excluir.");
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaConta();
        $conta = $persistencia->getById($id);
        if ($conta === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($conta === null) {
            $this->responderNaoEncontrado("Conta não encontrada.");
            return;
        }
        $emUso = $persistencia->contarRecebimentos($id, false);
        if ($emUso === null) {
            $this->responderErroInterno();
            return;
        }
        if ($emUso > 0) {
            $this->responderErro("Esta conta está ligada a um meio de pagamento. Troque a conta do meio de pagamento antes de excluí-la.", HttpStatus::CONFLICT);
            return;
        }
        $antes = $conta->getRecorteAuditoria();
        $gravou = $this->emTransacao(function () use ($persistencia, $conta, $antes) {
            return $persistencia->delete($conta)
                && $this->auditar(ModelAuditoria::CONTA_REMOVER, ModelAuditoria::ENTIDADE_CONTA, $conta->getId(), $antes, null);
        });
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSemConteudo();
    }

    /**
     * Chave PIX no formato do tipo escolhido (ModelConta::normalizarChave), com os dígitos do CPF/CNPJ e o e-mail conferidos.
     */
    private function lerChave($tipoChave, $validate) {
        if (!ModelConta::isTipoChaveValido($tipoChave)) {
            $validate->addError("tipo_chave", "Escolha o tipo da chave PIX.");
            return null;
        }
        $texto = $this->getTexto("chave");
        $validate->required("chave", $texto);
        if ($texto === null) {
            return null;
        }
        $chave = ModelConta::normalizarChave($tipoChave, $texto);
        if ($chave === null) {
            $validate->addError("chave", "A chave PIX não está no formato de " . ModelConta::getTipoChaveDescricao($tipoChave) . ".");
            return null;
        }
        if ($tipoChave === ModelConta::CHAVE_CPF) {
            $validate->cpf("chave", $chave);
        }
        if ($tipoChave === ModelConta::CHAVE_CNPJ) {
            $validate->cnpj("chave", $chave);
        }
        if ($tipoChave === ModelConta::CHAVE_EMAIL) {
            $validate->email("chave", $chave);
        }
        return $chave;
    }

}
