<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Endereço de entrega salvo pelo cliente (até 5, um só padrão). O pedido não aponta para ele: guarda a própria fotografia.
 * @author Walter Felipe Bachmann
 * @since 28/11/2026
 */
class ModelEndereco implements JsonSerializable {

    const LIMITE_POR_CLIENTE = 5;
    const TAMANHO_APELIDO = 30;

    private $id;
    private $idUsuario;
    private $apelido;
    private $cep;
    private $logradouro;
    private $numero;
    private $complemento;
    private $bairro;
    private $cidade;
    private $uf;
    private $padrao = 0;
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

    /** Id do usuário. */
    public function getIdUsuario() {
        return $this->idUsuario;
    }

    /** Define o id do usuário. */
    public function setIdUsuario($idUsuario) {
        $this->idUsuario = $idUsuario;
        return $this;
    }

    /** Apelido. */
    public function getApelido() {
        return $this->apelido;
    }

    /** Define o apelido. */
    public function setApelido($apelido) {
        $this->apelido = $apelido;
        return $this;
    }

    /** CEP, só dígitos. */
    public function getCep() {
        return $this->cep;
    }

    /** Define o CEP. */
    public function setCep($cep) {
        $this->cep = $cep;
        return $this;
    }

    /** Logradouro. */
    public function getLogradouro() {
        return $this->logradouro;
    }

    /** Define o logradouro. */
    public function setLogradouro($logradouro) {
        $this->logradouro = $logradouro;
        return $this;
    }

    /** Número do endereço. */
    public function getNumero() {
        return $this->numero;
    }

    /** Define o número. */
    public function setNumero($numero) {
        $this->numero = $numero;
        return $this;
    }

    /** Complemento. */
    public function getComplemento() {
        return $this->complemento;
    }

    /** Define o complemento. */
    public function setComplemento($complemento) {
        $this->complemento = $complemento;
        return $this;
    }

    /** Bairro. */
    public function getBairro() {
        return $this->bairro;
    }

    /** Define o bairro. */
    public function setBairro($bairro) {
        $this->bairro = $bairro;
        return $this;
    }

    /** Cidade. */
    public function getCidade() {
        return $this->cidade;
    }

    /** Define a cidade. */
    public function setCidade($cidade) {
        $this->cidade = $cidade;
        return $this;
    }

    /** UF, com 2 letras. */
    public function getUf() {
        return $this->uf;
    }

    /** Define a UF. */
    public function setUf($uf) {
        $this->uf = $uf;
        return $this;
    }

    /** Indica se é o endereço padrão. */
    public function getPadrao() {
        return $this->padrao;
    }

    /** Define se é o padrão. */
    public function setPadrao($padrao) {
        $this->padrao = $padrao;
        return $this;
    }

    /** Data e hora de criação. */
    public function getCriadoEm() {
        return $this->criadoEm;
    }

    /** Define a data de criação. */
    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    /** Data e hora da última atualização. */
    public function getAtualizadoEm() {
        return $this->atualizadoEm;
    }

    /** Define a data de atualização. */
    public function setAtualizadoEm($atualizadoEm) {
        $this->atualizadoEm = $atualizadoEm;
        return $this;
    }

    /** Endereço padrão do cliente. */
    public function isPadrao() {
        return (int) $this->padrao === 1;
    }

    /**
     * Formato da API (cliente dono): {id, apelido, cep, logradouro, numero, complemento, bairro, cidade, uf, padrao}.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "id" => (int) $this->id,
            "apelido" => $this->apelido,
            "cep" => $this->cep,
            "logradouro" => $this->logradouro,
            "numero" => $this->numero,
            "complemento" => $this->complemento,
            "bairro" => $this->bairro,
            "cidade" => $this->cidade,
            "uf" => $this->uf,
            "padrao" => $this->isPadrao()
        ];
    }

}
