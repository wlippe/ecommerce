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

    protected function getPersistencia() {
        return new PersistenciaCor();
    }

    protected function criarModel() {
        return new ModelCor();
    }

    protected function getTamanhoMaximoNome() {
        return self::TAMANHO_NOME;
    }

    protected function getRotulo() {
        return "uma cor";
    }

    protected function preencherModel($model, $validate, $novo) {
        $hex = $this->getTexto("hex");
        $validate->required("hex", $hex)->hexadecimal("hex", $hex);
        if ($hex !== null) {
            $model->setHex(strtolower($hex));
        }
    }

}
