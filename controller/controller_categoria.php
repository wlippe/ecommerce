<?php

namespace Controller;

use Model\ModelCategoria;
use Persistencia\PersistenciaCategoria;

/**
 * API das categorias de produto, nome até 50 caracteres.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ControllerCategoria extends ControllerAtributo {

    const TAMANHO_NOME = 50;

    protected function getPersistencia() {
        return new PersistenciaCategoria();
    }

    protected function criarModel() {
        return new ModelCategoria();
    }

    protected function getTamanhoMaximoNome() {
        return self::TAMANHO_NOME;
    }

    protected function getRotulo() {
        return "uma categoria";
    }

}
