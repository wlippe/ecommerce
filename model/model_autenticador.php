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

    public function getSegredo() {
        return $this->segredo;
    }

    public function setSegredo($segredo) {
        $this->segredo = $segredo;
        return $this;
    }

    public function getUri() {
        return $this->uri;
    }

    public function setUri($uri) {
        $this->uri = $uri;
        return $this;
    }

    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "segredo" => $this->segredo,
            "uri" => $this->uri
        ];
    }

}
