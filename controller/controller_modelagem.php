<?php

namespace Controller;

use Model\ModelModelagem;
use Persistencia\PersistenciaModelagem;

/**
 * API das modelagens (tipo de corte: T-shirt, Oversize...), nome até 30 caracteres.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ControllerModelagem extends ControllerAtributo {

    const TAMANHO_NOME = 30;

    protected function getPersistencia() {
        return new PersistenciaModelagem();
    }

    protected function criarModel() {
        return new ModelModelagem();
    }

    protected function getTamanhoMaximoNome() {
        return self::TAMANHO_NOME;
    }

    protected function getRotulo() {
        return "uma modelagem";
    }

}
