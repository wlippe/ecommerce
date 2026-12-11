<?php

namespace Controller;

use Utils\HttpStatus;
use Utils\Validate;

/**
 * Base dos cadastros simples de opções (tamanho, cor, modelagem): listar, salvar e remover.
 * Cada filho informa a persistência, o model e o tamanho do nome; campos extras entram em preencherModel.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
abstract class ControllerAtributo extends ControllerPadrao {

    /** Persistência do cadastro que o filho gerencia. */
    /** Persistência do cadastro que o filho gerencia. */
    abstract protected function getPersistencia();

    /** Cria o model vazio do tipo gerenciado. */
    /** Cria o model vazio do tipo gerenciado. */
    abstract protected function criarModel();

    /** Tamanho máximo do nome, igual ao da coluna. */
    /** Tamanho máximo do nome, igual ao da coluna. */
    abstract protected function getTamanhoMaximoNome();

    /**
     * Nome do item nas mensagens: "tamanho", "cor"...
     */
    abstract protected function getRotulo();

    /**
     * Ajusta o nome antes de validar duplicados (ex.: tamanho em maiúsculas).
     */
    protected function normalizarNome($nome) {
        return $nome;
    }

    /**
     * Lê e valida os campos além do nome (ex.: hex da cor).
     */
    protected function preencherModel($model, $validate, $novo) {
    }

    /**
     * GET: lista todos os itens (cada model serializa {id, nome, hex?}).
     */
    public function listar() {
        $persistencia = $this->getPersistencia();
        $itens = $persistencia->getAllModels();
        if ($itens === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($itens);
    }

    /**
     * POST: cria (sem id) ou altera (com id) o item; o nome não pode se repetir.
     */
    public function salvar() {
        $id = $this->getInteiro("id");
        $nome = $this->getTexto("nome");
        if ($nome !== null) {
            $nome = $this->normalizarNome($nome);
        }

        $persistencia = $this->getPersistencia();
        $model = $this->criarModel();
        if ($id !== null) {
            $model = $persistencia->getById($id);
            if ($model === null && $persistencia->isErro()) {
                $this->responderErroInterno();
                return;
            }
            if ($model === null) {
                $this->responderNaoEncontrado();
                return;
            }
        }

        $validate = new Validate();
        $validate->required("nome", $nome)->max("nome", $nome, $this->getTamanhoMaximoNome());
        if ($nome !== null) {
            $existente = $persistencia->getByNome($nome);
            if ($existente === null && $persistencia->isErro()) {
                $this->responderErroInterno();
                return;
            }
            if ($existente !== null && (int) $existente->getId() !== (int) $id) {
                $validate->addError("nome", $this->getMensagemNomeDuplicado());
            }
        }
        $this->preencherModel($model, $validate, $id === null);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $model->setNome($nome);
        if ($id === null) {
            if ($persistencia->insere($model) === null) {
                $this->responderFalhaAoSalvar($persistencia);
                return;
            }
            $this->responderCriado($model);
            return;
        }

        if (!$persistencia->altera($model)) {
            $this->responderFalhaAoSalvar($persistencia);
            return;
        }
        $this->responderSucesso($model);
    }

    /**
     * Insert/update recusado: nome gravado por outra requisição depois da conferência vira 422; o resto, 500.
     */
    private function responderFalhaAoSalvar($persistencia) {
        if ($persistencia->isDuplicidade()) {
            $validate = new Validate();
            $validate->addError("nome", $this->getMensagemNomeDuplicado());
            $this->responderErroValidacao($validate);
            return;
        }
        $this->responderErro("Não foi possível salvar. Tente novamente.", HttpStatus::INTERNAL_SERVER_ERROR);
    }

    /** Mensagem de nome já existente, com o rótulo do filho. */
    /** Mensagem de nome já existente, com o rótulo do filho. */
    private function getMensagemNomeDuplicado() {
        return "Já existe " . $this->getRotulo() . " com este nome.";
    }

    /**
     * POST: remove o item; responde 409 se ele estiver em uso por algum produto.
     */
    public function remover() {
        $id = $this->getInteiro("id");
        if ($id === null) {
            $validate = new Validate();
            $validate->addError("id", "Informe o item a remover.");
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = $this->getPersistencia();
        $model = $persistencia->getById($id);
        if ($model === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($model === null) {
            $this->responderNaoEncontrado();
            return;
        }
        if ($persistencia->isEmUso($id)) {
            $this->responderErro("Não foi possível remover: " . $this->getRotulo() . " em uso por algum produto.", HttpStatus::CONFLICT);
            return;
        }
        if (!$persistencia->delete($model)) {
            $this->responderErro("Não foi possível remover. Tente novamente.", HttpStatus::INTERNAL_SERVER_ERROR);
            return;
        }
        $this->responderSemConteudo();
    }

}
