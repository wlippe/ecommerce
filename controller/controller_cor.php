<?php

namespace Controller;

use Model\ModelCor;
use Persistencia\PersistenciaCor;

/**
 * API das cores: nome (até 30 caracteres) e hex obrigatório no formato #rrggbb.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ControllerCor extends ControllerAtributo {

    const TAMANHO_NOME = 30;

    /** Persistência das cores. */
    /** Persistência das cores. */
    protected function getPersistencia() {
        return new PersistenciaCor();
    }

    /** Cria uma cor vazia. */
    /** Cria uma cor vazia. */
    protected function criarModel() {
        return new ModelCor();
    }

    /** Tamanho máximo do nome da cor. */
    /** Tamanho máximo do nome da cor. */
    protected function getTamanhoMaximoNome() {
        return self::TAMANHO_NOME;
    }

    /** Rótulo usado nas mensagens de nome duplicado. */
    /** Rótulo usado nas mensagens de nome duplicado. */
    protected function getRotulo() {
        return "uma cor";
    }

    /** Lê e valida o hexadecimal da cor, gravado em minúsculas. */
    /** Lê e valida o hexadecimal da cor, gravado em minúsculas. */
    protected function preencherModel($model, $validate, $novo) {
        $hex = $this->getTexto("hex");
        $validate->required("hex", $hex)->hexadecimal("hex", $hex);
        if ($hex !== null) {
            $model->setHex(strtolower($hex));
        }
    }

}
