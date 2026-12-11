<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Item que o cliente pediu para devolver ou trocar (E45): a quantidade pedida, a variação desejada na troca e a avaliação do
 * painel (aceita e voltou; o que não volta é avaria). produto, id_produto, cor, tamanho e preco vêm do item do pedido
 * (fotografia) e cor/tamanho desejados da variação nova; são lidos por JOIN, não são colunas.
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ModelSolicitacao implements JsonSerializable {

    private $id;
    private $idDevolucao;
    private $idItem;
    private $quantidade;
    private $idVariacao;
    // Variação comprada no item (não é coluna): na troca a desejada precisa ser outra.
    private $idVariacaoItem;
    private $aceita;
    private $voltou;
    private $produto;
    private $idProduto;
    private $cor;
    private $tamanho;
    private $preco;
    private $corDesejada;
    private $tamanhoDesejado;

    /** Id da solicitação. */
    public function getId() {
        return $this->id;
    }

    /** Define o id da solicitação. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Id da devolução ou troca. */
    public function getIdDevolucao() {
        return $this->idDevolucao;
    }

    /** Define o id da devolução ou troca. */
    public function setIdDevolucao($idDevolucao) {
        $this->idDevolucao = $idDevolucao;
        return $this;
    }

    /** Id do item do pedido que o cliente quer devolver ou trocar. */
    public function getIdItem() {
        return $this->idItem;
    }

    /** Define o id do item do pedido que o cliente quer devolver ou trocar. */
    public function setIdItem($idItem) {
        $this->idItem = $idItem;
        return $this;
    }

    /** Quantidade pedida do item. */
    public function getQuantidade() {
        return $this->quantidade;
    }

    /** Define a quantidade pedida do item. */
    public function setQuantidade($quantidade) {
        $this->quantidade = $quantidade;
        return $this;
    }

    /** Id da variação desejada na troca (null na devolução). */
    public function getIdVariacao() {
        return $this->idVariacao;
    }

    /** Define o id da variação desejada na troca (null na devolução). */
    public function setIdVariacao($idVariacao) {
        $this->idVariacao = $idVariacao;
        return $this;
    }

    /** Quantidade aceita na avaliação (null até avaliar). */
    public function getAceita() {
        return $this->aceita;
    }

    /** Define a quantidade aceita na avaliação (null até avaliar). */
    public function setAceita($aceita) {
        $this->aceita = $aceita;
        return $this;
    }

    /** Quantidade aceita que voltou ao estoque (o resto é avaria; null até avaliar). */
    public function getVoltou() {
        return $this->voltou;
    }

    /** Define a quantidade aceita que voltou ao estoque (o resto é avaria; null até avaliar). */
    public function setVoltou($voltou) {
        $this->voltou = $voltou;
        return $this;
    }

    /** Nome do produto (fotografia do item; vem do JOIN). */
    public function getProduto() {
        return $this->produto;
    }

    /** Define o nome do produto (fotografia do item; vem do JOIN). */
    public function setProduto($produto) {
        $this->produto = $produto;
        return $this;
    }

    /** Id do produto do item (vem do JOIN). */
    public function getIdProduto() {
        return $this->idProduto;
    }

    /** Define o id do produto do item (vem do JOIN). */
    public function setIdProduto($idProduto) {
        $this->idProduto = $idProduto;
        return $this;
    }

    /** Cor do item comprado (fotografia; vem do JOIN). */
    public function getCor() {
        return $this->cor;
    }

    /** Define a cor do item comprado (fotografia; vem do JOIN). */
    public function setCor($cor) {
        $this->cor = $cor;
        return $this;
    }

    /** Tamanho do item comprado (fotografia; vem do JOIN). */
    public function getTamanho() {
        return $this->tamanho;
    }

    /** Define o tamanho do item comprado (fotografia; vem do JOIN). */
    public function setTamanho($tamanho) {
        $this->tamanho = $tamanho;
        return $this;
    }

    /** Preço cobrado do item, em reais (fotografia; vem do JOIN). */
    public function getPreco() {
        return $this->preco;
    }

    /** Define o preço cobrado do item, em reais (fotografia; vem do JOIN). */
    public function setPreco($preco) {
        $this->preco = $preco;
        return $this;
    }

    /** Cor da variação desejada na troca (vem do JOIN). */
    public function getCorDesejada() {
        return $this->corDesejada;
    }

    /** Define a cor da variação desejada na troca (vem do JOIN). */
    public function setCorDesejada($corDesejada) {
        $this->corDesejada = $corDesejada;
        return $this;
    }

    /** Tamanho da variação desejada na troca (vem do JOIN). */
    public function getTamanhoDesejado() {
        return $this->tamanhoDesejado;
    }

    /** Define o tamanho da variação desejada na troca (vem do JOIN). */
    public function setTamanhoDesejado($tamanhoDesejado) {
        $this->tamanhoDesejado = $tamanhoDesejado;
        return $this;
    }

    /** Id da variação comprada no item (não é coluna). */
    public function getIdVariacaoItem() {
        return $this->idVariacaoItem;
    }

    /** Define o id da variação comprada no item (não é coluna). */
    public function setIdVariacaoItem($idVariacaoItem) {
        $this->idVariacaoItem = $idVariacaoItem;
        return $this;
    }

    /** A solicitação já foi avaliada pelo painel (aceita preenchida). */
    public function isAvaliada() {
        return $this->aceita !== null;
    }

    /**
     * Formato da API: o item pedido, a variação desejada (só na troca) e a avaliação (null até avaliar).
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $desejada = null;
        if ($this->idVariacao !== null) {
            $desejada = ["idVariacao" => (int) $this->idVariacao, "cor" => $this->corDesejada, "tamanho" => $this->tamanhoDesejado];
        }
        $aceita = null;
        $voltou = null;
        if ($this->isAvaliada()) {
            $aceita = (int) $this->aceita;
            $voltou = (int) $this->voltou;
        }
        return [
            "id" => (int) $this->id,
            "idItem" => (int) $this->idItem,
            "produto" => $this->produto,
            "cor" => $this->cor,
            "tamanho" => $this->tamanho,
            "quantidade" => (int) $this->quantidade,
            "desejada" => $desejada,
            "aceita" => $aceita,
            "voltou" => $voltou
        ];
    }

}
