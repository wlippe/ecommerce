<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Pergunta frequente da loja: pergunta e resposta em texto puro (quem exibe escapa), na ordem definida no painel.
 * @author Walter Felipe Bachmann
 * @since 29/11/2026
 */
class ModelPergunta implements JsonSerializable {

    const TAMANHO_PERGUNTA = 200;
    const TAMANHO_RESPOSTA = 5000;

    private $id;
    private $pergunta;
    private $resposta;
    private $ordem = 0;
    private $ativo = 1;
    private $criadoEm;
    private $atualizadoEm;

    /** Id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Texto da pergunta (texto puro). */
    public function getPergunta() {
        return $this->pergunta;
    }

    /** Define o texto da pergunta (texto puro). */
    public function setPergunta($pergunta) {
        $this->pergunta = $pergunta;
        return $this;
    }

    /** Resposta da pergunta (texto puro; linha em branco separa parágrafos). */
    public function getResposta() {
        return $this->resposta;
    }

    /** Define a resposta da pergunta (texto puro; linha em branco separa parágrafos). */
    public function setResposta($resposta) {
        $this->resposta = $resposta;
        return $this;
    }

    /** Posição da pergunta na lista (menor primeiro). */
    public function getOrdem() {
        return $this->ordem;
    }

    /** Define a posição da pergunta na lista (menor primeiro). */
    public function setOrdem($ordem) {
        $this->ordem = $ordem;
        return $this;
    }

    /** Indica se a pergunta aparece na loja (1) ou fica oculta (0). */
    public function getAtivo() {
        return $this->ativo;
    }

    /** Define se a pergunta aparece na loja (1) ou fica oculta (0). */
    public function setAtivo($ativo) {
        $this->ativo = $ativo;
        return $this;
    }

    /** Pergunta exibida na loja (ativo = 1). */
    public function isAtivo() {
        return (int) $this->ativo === 1;
    }

    /** Data e hora de criação do registro. */
    public function getCriadoEm() {
        return $this->criadoEm;
    }

    /** Define a data e hora de criação do registro. */
    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    /** Data e hora da última alteração do registro. */
    public function getAtualizadoEm() {
        return $this->atualizadoEm;
    }

    /** Define a data e hora da última alteração do registro. */
    public function setAtualizadoEm($atualizadoEm) {
        $this->atualizadoEm = $atualizadoEm;
        return $this;
    }

    /**
     * Formato da API: pergunta e resposta saem como texto puro; quem exibe escapa (a tela só interpola, nunca HTML).
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "id" => (int) $this->id,
            "pergunta" => $this->pergunta,
            "resposta" => $this->resposta,
            "ordem" => (int) $this->ordem,
            "ativo" => $this->isAtivo(),
            "atualizadoEm" => $this->atualizadoEm
        ];
    }

}
