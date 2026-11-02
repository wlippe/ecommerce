<?php

namespace Controller;

use Model\ModelModelo;
use Persistencia\PersistenciaModelo;

/**
 * API das modelagens (tipo de corte: T-shirt, Oversize...), nome até 30 caracteres.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ControllerModelo extends ControllerAtributo {

    const TAMANHO_NOME = 30;

    protected function getPersistencia() {
        return new PersistenciaModelo();
    }

    protected function criarModel() {
        return new ModelModelo();
    }

    protected function getTamanhoMaximoNome() {
        return self::TAMANHO_NOME;
    }

    protected function getRotulo() {
        return "uma modelagem";
    }

}
