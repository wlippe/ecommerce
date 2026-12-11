<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Um motivo de devolução recente (não é tabela): data, situação da devolução e o texto livre que o cliente escreveu (texto puro).
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ModelMotivo implements JsonSerializable {

    private $data;
    private $situacao;
    private $texto;

    /** Retorna a data do registro. */
    public function getData() {
        return $this->data;
    }

    /** Define a data do registro. */
    public function setData($data) {
        $this->data = $data;
        return $this;
    }

    /** Retorna a situação. */
    public function getSituacao() {
        return $this->situacao;
    }

    /** Define a situação. */
    public function setSituacao($situacao) {
        $this->situacao = (int) $situacao;
        return $this;
    }

    /** Retorna o texto. */
    public function getTexto() {
        return $this->texto;
    }

    /** Define o texto. */
    public function setTexto($texto) {
        $this->texto = $texto;
        return $this;
    }

    /** Texto da situação da devolução, ou null se desconhecida. */
    public function getSituacaoDescricao() {
        if (isset(ModelDevolucao::SITUACOES[$this->situacao])) {
            return ModelDevolucao::SITUACOES[$this->situacao];
        }
        return null;
    }

    /**
     * Formato da API: {data, situacao, situacaoDescricao, texto}.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return ["data" => $this->data, "situacao" => $this->situacao, "situacaoDescricao" => $this->getSituacaoDescricao(), "texto" => $this->texto];
    }

}
