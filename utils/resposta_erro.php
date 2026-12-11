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

    /** Código do erro. */
    public function getCode() {
        return $this->code;
    }

    /** Define o código do erro. */
    public function setCode($code) {
        $this->code = $code;
        return $this;
    }

    /** Mensagem do erro. */
    public function getMessage() {
        return $this->message;
    }

    /** Define a mensagem do erro. */
    public function setMessage($message) {
        $this->message = $message;
        return $this;
    }

    /** Detalhes do erro, por campo. */
    public function getDetails() {
        return $this->details;
    }

    /** Define os detalhes do erro. */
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
