<?php

namespace Controller;

use Model\ModelCategoria;
use Persistencia\PersistenciaCategoria;

/**
 * API das categorias de produto: nome até 30 caracteres, ordem de exibição e situação (ativa ou não).
 * @author Walter Felipe Bachmann
 * @since 29/11/2026
 */
class ControllerCategoria extends ControllerAtributo {

    const TAMANHO_NOME = 30;

    /** Persistência das categorias. */
    /** Persistência das categorias. */
    protected function getPersistencia() {
        return new PersistenciaCategoria();
    }

    /** Cria uma categoria vazia. */
    /** Cria uma categoria vazia. */
    protected function criarModel() {
        return new ModelCategoria();
    }

    /** Tamanho máximo do nome da categoria. */
    /** Tamanho máximo do nome da categoria. */
    protected function getTamanhoMaximoNome() {
        return self::TAMANHO_NOME;
    }

    /** Rótulo usado nas mensagens de nome duplicado. */
    /** Rótulo usado nas mensagens de nome duplicado. */
    protected function getRotulo() {
        return "uma categoria";
    }

    /**
     * GET público: só as categorias ativas, por ordem e nome.
     */
    public function listar() {
        $persistencia = new PersistenciaCategoria();
        $categorias = $persistencia->getAtivas();
        if ($categorias === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($categorias);
    }

    /**
     * GET do painel: todas as categorias, ativas ou não.
     */
    public function todas() {
        $persistencia = new PersistenciaCategoria();
        $categorias = $persistencia->getAllModels();
        if ($categorias === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($categorias);
    }

    /**
     * Ordem opcional (categoria nova sem ordem entra no fim) e "ativo" (sem o campo, mantém o atual; nova nasce ativa).
     */
    protected function preencherModel($model, $validate, $novo) {
        $ordem = $this->getInteiro("ordem");
        $validate->minValor("ordem", $ordem, 0);
        if ($ordem !== null) {
            $model->setOrdem($ordem);
        } elseif ($novo) {
            $persistencia = $this->getPersistencia();
            $model->setOrdem($persistencia->getProximaOrdem());
        }

        $ativo = $this->getBooleano("ativo");
        if ($ativo !== null) {
            if ($ativo) {
                $model->setAtivo(1);
            } else {
                $model->setAtivo(0);
            }
        }
    }

}
