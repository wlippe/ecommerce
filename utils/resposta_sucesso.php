<?php

namespace Utils;

use JsonSerializable;

/**
 * Corpo da resposta de sucesso da API: {"data": ..., "meta": ...}.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class RespostaSucesso implements JsonSerializable {

    private $data;
    private $meta = null;

    public function getData() {
        return $this->data;
    }

    public function setData($data) {
        $this->data = $data;
        return $this;
    }

    public function getMeta() {
        return $this->meta;
    }

    public function setMeta($meta) {
        $this->meta = $meta;
        return $this;
    }

    /**
     * Define o formato do JSON; meta só aparece quando informado.
     */
    public function jsonSerialize(): mixed {
        $json = ["data" => $this->data];
        if ($this->meta !== null) {
            $json["meta"] = $this->meta;
        }
        return $json;
    }

}
