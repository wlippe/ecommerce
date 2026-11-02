<?php

namespace Controller;

use Persistencia\PersistenciaProduto;

/**
 * API pública da vitrine (catálogo): só produtos publicados.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ControllerHome extends ControllerPadrao {

    /**
     * GET: produtos publicados com cores (estoque por tamanho) e imagens.
     */
    public function produtos() {
        $persistencia = new PersistenciaProduto();
        $produtos = $persistencia->carregarRelacionamentos($persistencia->getPublicados());
        if ($produtos === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($produtos);
    }

}
