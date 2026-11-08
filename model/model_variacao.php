<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Variação do produto (cor x tamanho) com a quantidade em estoque (físico).
 * produto, cor e tamanho são relacionamentos carregados pela persistência (não são colunas); reservado é a soma das
 * reservas ativas dos pedidos aguardando pagamento (PersistenciaVariacao::carregarReservado), também sem coluna.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ModelVariacao implements JsonSerializable {

    const LIMITE_ESTOQUE_BAIXO = 5;
    const QUANTIDADE_MAXIMA = 999999;

    private $id;
    private $idProduto;
    private $idCor;
    private $idTamanho;
    private $quantidade = 0;

    // Relacionamentos: não são colunas, a persistência não grava.
    private $produto = null;
    private $cor = null;
    private $tamanho = null;
    private $reservado = 0;

    public function getId() {
        return $this->id;
    }

    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    public function getIdProduto() {
        return $this->idProduto;
    }

    public function setIdProduto($idProduto) {
        $this->idProduto = $idProduto;
        return $this;
    }

    public function getIdCor() {
        return $this->idCor;
    }

    public function setIdCor($idCor) {
        $this->idCor = $idCor;
        return $this;
    }

    public function getIdTamanho() {
        return $this->idTamanho;
    }

    public function setIdTamanho($idTamanho) {
        $this->idTamanho = $idTamanho;
        return $this;
    }

    public function getQuantidade() {
        return $this->quantidade;
    }

    public function setQuantidade($quantidade) {
        $this->quantidade = $quantidade;
        return $this;
    }

    public function getProduto() {
        return $this->produto;
    }

    public function setProduto($produto) {
        $this->produto = $produto;
        return $this;
    }

    public function getCor() {
        return $this->cor;
    }

    public function setCor($cor) {
        $this->cor = $cor;
        return $this;
    }

    public function getTamanho() {
        return $this->tamanho;
    }

    public function setTamanho($tamanho) {
        $this->tamanho = $tamanho;
        return $this;
    }

    public function getReservado() {
        return $this->reservado;
    }

    public function setReservado($reservado) {
        $this->reservado = $reservado;
        return $this;
    }

    /**
     * Unidades que podem ser vendidas agora: o físico menos o reservado ativo (nunca negativo).
     */
    public function getDisponivel() {
        $disponivel = (int) $this->quantidade - (int) $this->reservado;
        if ($disponivel < 0) {
            return 0;
        }
        return $disponivel;
    }

    public function isSemEstoque() {
        return (int) $this->quantidade <= 0;
    }

    /**
     * Estoque baixo: tem unidades, mas no máximo LIMITE_ESTOQUE_BAIXO.
     */
    public function isEstoqueBaixo() {
        return !$this->isSemEstoque() && (int) $this->quantidade <= self::LIMITE_ESTOQUE_BAIXO;
    }

    /**
     * Formato da API (tabela "Estoque por variação" e alertas): {id, idProduto, nomeProduto, sku, cor, tamanho, quantidade,
     * reservado, disponivel}; quantidade é o físico.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $nome = null;
        $sku = null;
        if ($this->produto !== null) {
            $nome = $this->produto->getNome();
            $sku = $this->produto->getSku();
        }

        $cor = null;
        if ($this->cor !== null) {
            $cor = $this->cor->getNome();
        }

        $tamanho = null;
        if ($this->tamanho !== null) {
            $tamanho = $this->tamanho->getNome();
        }

        return [
            "id" => (int) $this->id,
            "idProduto" => (int) $this->idProduto,
            "nomeProduto" => $nome,
            "sku" => $sku,
            "cor" => $cor,
            "tamanho" => $tamanho,
            "quantidade" => (int) $this->quantidade,
            "reservado" => (int) $this->reservado,
            "disponivel" => $this->getDisponivel()
        ];
    }

}
