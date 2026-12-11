<?php

namespace Controller;

use Model\ModelTamanho;
use Persistencia\PersistenciaTamanho;

/**
 * API dos tamanhos: nome em maiúsculas (até 6 caracteres) e ordem de exibição.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ControllerTamanho extends ControllerAtributo {

    const TAMANHO_NOME = 6;

    /** Persistência dos tamanhos. */
    protected function getPersistencia() {
        return new PersistenciaTamanho();
    }

    /** Cria um tamanho vazio. */
    protected function criarModel() {
        return new ModelTamanho();
    }

    /** Tamanho máximo do nome (6). */
    protected function getTamanhoMaximoNome() {
        return self::TAMANHO_NOME;
    }

    /** Texto usado nas mensagens ("um tamanho"). */
    protected function getRotulo() {
        return "um tamanho";
    }

    /** Nome do tamanho em maiúsculas. */
    protected function normalizarNome($nome) {
        return mb_strtoupper($nome);
    }

    /**
     * Ordem opcional; tamanho novo sem ordem entra no fim da lista.
     */
    protected function preencherModel($model, $validate, $novo) {
        $ordem = $this->getInteiro("ordem");
        $validate->minValor("ordem", $ordem, 0);
        if ($ordem !== null) {
            $model->setOrdem($ordem);
            return;
        }
        if ($novo) {
            $persistencia = $this->getPersistencia();
            $model->setOrdem($persistencia->getProximaOrdem());
        }
    }

}
