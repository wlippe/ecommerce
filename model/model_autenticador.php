<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Dados para cadastrar a conta no aplicativo autenticador ao ativar as duas etapas (model sem tabela): o segredo provisório
 * agrupado de 4 em 4, para digitar à mão, e o endereço otpauth:// que vira o QR Code no próprio navegador.
 * @author Walter Felipe Bachmann
 * @since 09/11/2026
 */
class ModelAutenticador implements JsonSerializable {

    private $segredo;
    private $uri;

    /** Segredo em Base32, agrupado de 4 em 4. */
    public function getSegredo() {
        return $this->segredo;
    }

    /** Define o segredo. */
    public function setSegredo($segredo) {
        $this->segredo = $segredo;
        return $this;
    }

    /** URI otpauth:// para o QR Code. */
    public function getUri() {
        return $this->uri;
    }

    /** Define a URI otpauth. */
    public function setUri($uri) {
        $this->uri = $uri;
        return $this;
    }

    /** Formato da API: {segredo, uri}. */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "segredo" => $this->segredo,
            "uri" => $this->uri
        ];
    }

}
