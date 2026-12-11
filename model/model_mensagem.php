<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Mensagem de um chamado de atendimento (E58), do cliente ou da loja (administrador). Texto puro: quem exibe escapa. Na API
 * do cliente a mensagem da loja sai como autor "Loja", nunca com o nome nem o id do administrador; no painel (setPainel) leva o nome dele.
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class ModelMensagem implements JsonSerializable {

    const TAMANHO_TEXTO = 2000;
    const AUTOR_LOJA = "Loja";

    private $id;
    private $idChamado;
    private $idUsuario;
    private $texto;
    private $criadoEm;
    private $autor;
    private $autorTipo;
    private $painel = false;

    /** Retorna o id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Retorna o id do chamado a que pertence. */
    public function getIdChamado() {
        return $this->idChamado;
    }

    /** Define o id do chamado a que pertence. */
    public function setIdChamado($idChamado) {
        $this->idChamado = $idChamado;
        return $this;
    }

    /** Retorna o id do usuário. */
    public function getIdUsuario() {
        return $this->idUsuario;
    }

    /** Define o id do usuário. */
    public function setIdUsuario($idUsuario) {
        $this->idUsuario = $idUsuario;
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

    /** Retorna a data e hora de criação (AAAA-MM-DD HH:MM:SS). */
    public function getCriadoEm() {
        return $this->criadoEm;
    }

    /** Define a data e hora de criação (AAAA-MM-DD HH:MM:SS). */
    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    /** Retorna o usuário que gerou o registro. */
    public function getAutor() {
        return $this->autor;
    }

    /** Define o usuário que gerou o registro. */
    public function setAutor($autor) {
        $this->autor = $autor;
        return $this;
    }

    /** Retorna quem escreveu a mensagem (cliente ou loja). */
    public function getAutorTipo() {
        return $this->autorTipo;
    }

    /** Define quem escreveu a mensagem (cliente ou loja). */
    public function setAutorTipo($autorTipo) {
        $this->autorTipo = $autorTipo;
        return $this;
    }

    /** Define se o JSON sai no formato do painel. */
    public function setPainel($painel) {
        $this->painel = (bool) $painel;
        return $this;
    }

    /**
     * A mensagem é da loja quando o autor é administrador.
     */
    public function isLoja() {
        return $this->autorTipo !== null && (int) $this->autorTipo === ModelUsuario::TIPO_ADMIN;
    }

    /** Formato da mensagem na API; para o cliente, o autor da loja sai como "Loja". */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $autor = $this->autor;
        if ($this->isLoja() && !$this->painel) {
            $autor = self::AUTOR_LOJA;
        }
        return [
            "id" => (int) $this->id,
            "texto" => $this->texto,
            "loja" => $this->isLoja(),
            "autor" => $autor,
            "criadoEm" => $this->criadoEm
        ];
    }

}
