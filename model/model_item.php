<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\Dinheiro;
use Utils\Upload;

/**
 * Item do pedido: fotografia do produto, da cor, do tamanho e dos preços na hora da compra. id_variacao e id_produto
 * viram NULL se o cadastro for excluído; o resto continua igual. Valores como o decimal do banco ("59.90").
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ModelItem implements JsonSerializable {

    private $id;
    private $idPedido;
    private $idVariacao;
    private $idProduto;
    private $produto;
    private $sku;
    private $cor;
    private $hex;
    private $tamanho;
    private $capa;
    private $preco = "0.00";
    private $precoNormal = "0.00";
    private $quantidade = 1;
    private $subtotal = "0.00";

    public function getId() {
        return $this->id;
    }

    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    public function getIdPedido() {
        return $this->idPedido;
    }

    public function setIdPedido($idPedido) {
        $this->idPedido = $idPedido;
        return $this;
    }

    public function getIdVariacao() {
        return $this->idVariacao;
    }

    public function setIdVariacao($idVariacao) {
        $this->idVariacao = $idVariacao;
        return $this;
    }

    public function getIdProduto() {
        return $this->idProduto;
    }

    public function setIdProduto($idProduto) {
        $this->idProduto = $idProduto;
        return $this;
    }

    public function getProduto() {
        return $this->produto;
    }

    public function setProduto($produto) {
        $this->produto = $produto;
        return $this;
    }

    public function getSku() {
        return $this->sku;
    }

    public function setSku($sku) {
        $this->sku = $sku;
        return $this;
    }

    public function getCor() {
        return $this->cor;
    }

    public function setCor($cor) {
        $this->cor = $cor;
        return $this;
    }

    public function getHex() {
        return $this->hex;
    }

    public function setHex($hex) {
        $this->hex = $hex;
        return $this;
    }

    public function getTamanho() {
        return $this->tamanho;
    }

    public function setTamanho($tamanho) {
        $this->tamanho = $tamanho;
        return $this;
    }

    public function getCapa() {
        return $this->capa;
    }

    public function setCapa($capa) {
        $this->capa = $capa;
        return $this;
    }

    public function getPreco() {
        return $this->preco;
    }

    public function setPreco($preco) {
        $this->preco = $preco;
        return $this;
    }

    public function getPrecoNormal() {
        return $this->precoNormal;
    }

    public function setPrecoNormal($precoNormal) {
        $this->precoNormal = $precoNormal;
        return $this;
    }

    public function getQuantidade() {
        return $this->quantidade;
    }

    public function setQuantidade($quantidade) {
        $this->quantidade = $quantidade;
        return $this;
    }

    public function getSubtotal() {
        return $this->subtotal;
    }

    public function setSubtotal($subtotal) {
        $this->subtotal = $subtotal;
        return $this;
    }

    /**
     * Endereço da capa guardada na fotografia, ou null (o arquivo some se o produto for excluído; a tela usa o ícone padrão).
     */
    public function getUrlCapa() {
        if ($this->capa === null || $this->capa === "") {
            return null;
        }
        return Upload::getUrl(ModelImagem::PASTA, $this->capa);
    }

    /**
     * Formato da API: {id, idVariacao, idProduto, produto, sku, cor, hex, tamanho, capa, preco, precoNormal, quantidade,
     * subtotal}; preco é o cobrado e precoNormal o sem promoção, em reais.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $idVariacao = null;
        if ($this->idVariacao !== null) {
            $idVariacao = (int) $this->idVariacao;
        }
        $idProduto = null;
        if ($this->idProduto !== null) {
            $idProduto = (int) $this->idProduto;
        }

        return [
            "id" => (int) $this->id,
            "idVariacao" => $idVariacao,
            "idProduto" => $idProduto,
            "produto" => $this->produto,
            "sku" => $this->sku,
            "cor" => $this->cor,
            "hex" => $this->hex,
            "tamanho" => $this->tamanho,
            "capa" => $this->getUrlCapa(),
            "preco" => Dinheiro::paraDecimal(Dinheiro::paraCentavos($this->preco)),
            "precoNormal" => Dinheiro::paraDecimal(Dinheiro::paraCentavos($this->precoNormal)),
            "quantidade" => (int) $this->quantidade,
            "subtotal" => Dinheiro::paraDecimal(Dinheiro::paraCentavos($this->subtotal))
        ];
    }

}
