<?php

namespace Model;

/**
 * Produto da vitrine: dados básicos e preços. Imagens e variações ficam em tabelas próprias.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ModelProduto {

    const STATUS_RASCUNHO = 0;
    const STATUS_PUBLICADO = 1;

    private $id;
    private $nome;
    private $sku;
    private $idCategoria;
    private $idModelo;
    private $preco;
    private $precoPromocional;
    private $status = self::STATUS_PUBLICADO;
    private $descricao;
    private $criadoEm;
    private $atualizadoEm;

    public function getId() {
        return $this->id;
    }

    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    public function getNome() {
        return $this->nome;
    }

    public function setNome($nome) {
        $this->nome = $nome;
        return $this;
    }

    public function getSku() {
        return $this->sku;
    }

    public function setSku($sku) {
        $this->sku = $sku;
        return $this;
    }

    public function getIdCategoria() {
        return $this->idCategoria;
    }

    public function setIdCategoria($idCategoria) {
        $this->idCategoria = $idCategoria;
        return $this;
    }

    public function getIdModelo() {
        return $this->idModelo;
    }

    public function setIdModelo($idModelo) {
        $this->idModelo = $idModelo;
        return $this;
    }

    public function getPreco() {
        return $this->preco;
    }

    public function setPreco($preco) {
        $this->preco = $preco;
        return $this;
    }

    public function getPrecoPromocional() {
        return $this->precoPromocional;
    }

    public function setPrecoPromocional($precoPromocional) {
        $this->precoPromocional = $precoPromocional;
        return $this;
    }

    public function getStatus() {
        return $this->status;
    }

    public function setStatus($status) {
        $this->status = $status;
        return $this;
    }

    public function getDescricao() {
        return $this->descricao;
    }

    public function setDescricao($descricao) {
        $this->descricao = $descricao;
        return $this;
    }

    public function getCriadoEm() {
        return $this->criadoEm;
    }

    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    public function getAtualizadoEm() {
        return $this->atualizadoEm;
    }

    public function setAtualizadoEm($atualizadoEm) {
        $this->atualizadoEm = $atualizadoEm;
        return $this;
    }

    public function isPublicado() {
        return (int) $this->status === self::STATUS_PUBLICADO;
    }

    /**
     * Está em promoção quando há preço promocional maior que zero (mesma regra do catálogo).
     */
    public function isPromocao() {
        return $this->precoPromocional !== null && (float) $this->precoPromocional > 0;
    }

    /**
     * Preço cobrado: o promocional quando em promoção, senão o normal.
     */
    public function getPrecoEfetivo() {
        if ($this->isPromocao()) {
            return (float) $this->precoPromocional;
        }
        return (float) $this->preco;
    }

}
