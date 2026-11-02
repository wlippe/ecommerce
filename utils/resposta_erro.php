<?php

namespace Utils;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Corpo da resposta de erro da API: {"error": {"code", "message", "details"}}.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class RespostaErro implements JsonSerializable {

    private $code;
    private $message;
    private $details = null;

    public function getCode() {
        return $this->code;
    }

    public function setCode($code) {
        $this->code = $code;
        return $this;
    }

    public function getMessage() {
        return $this->message;
    }

    public function setMessage($message) {
        $this->message = $message;
        return $this;
    }

    public function getDetails() {
        return $this->details;
    }

    public function setDetails($details) {
        $this->details = $details;
        return $this;
    }

    /**
     * Define o formato do JSON; details só aparece quando informado.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $erro = [
            "code" => $this->code,
            "message" => $this->message
        ];
        if ($this->details !== null) {
            $erro["details"] = $this->details;
        }
        return ["error" => $erro];
    }

}
