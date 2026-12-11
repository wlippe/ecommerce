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
    // Fotografia do custo do produto na compra; null se ele não tinha custo. Nunca sai no JSON do cliente.
    private $custo;
    private $comCusto = false;
    private $quantidade = 1;
    private $subtotal = "0.00";
    // Desconto das promoções automáticas (E53) nesta linha; o subtotal continua sendo preço x quantidade.
    private $descontoPromocao = "0.00";
    // E54: a avaliação do cliente sobre este item (relacionamento, só no detalhe do pedido do cliente) e se ainda pode avaliar.
    private $avaliacao;
    private $avaliavel;

    /** Retorna o id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Retorna a avaliação do produto. */
    public function getAvaliacao() {
        return $this->avaliacao;
    }

    /** Define a avaliação do produto. */
    public function setAvaliacao($avaliacao) {
        $this->avaliacao = $avaliacao;
        return $this;
    }

    /** Define se o item já pode ser avaliado. */
    public function setAvaliavel($avaliavel) {
        $this->avaliavel = (bool) $avaliavel;
        return $this;
    }

    /** Retorna o id do pedido. */
    public function getIdPedido() {
        return $this->idPedido;
    }

    /** Define o id do pedido. */
    public function setIdPedido($idPedido) {
        $this->idPedido = $idPedido;
        return $this;
    }

    /** Retorna o id da variação (cor e tamanho) do produto. */
    public function getIdVariacao() {
        return $this->idVariacao;
    }

    /** Define o id da variação (cor e tamanho) do produto. */
    public function setIdVariacao($idVariacao) {
        $this->idVariacao = $idVariacao;
        return $this;
    }

    /** Retorna o id do produto. */
    public function getIdProduto() {
        return $this->idProduto;
    }

    /** Define o id do produto. */
    public function setIdProduto($idProduto) {
        $this->idProduto = $idProduto;
        return $this;
    }

    /** Retorna o produto. */
    public function getProduto() {
        return $this->produto;
    }

    /** Define o produto. */
    public function setProduto($produto) {
        $this->produto = $produto;
        return $this;
    }

    /** Retorna o SKU do produto (fotografia na compra). */
    public function getSku() {
        return $this->sku;
    }

    /** Define o SKU do produto (fotografia na compra). */
    public function setSku($sku) {
        $this->sku = $sku;
        return $this;
    }

    /** Retorna o nome da cor do item na compra. */
    public function getCor() {
        return $this->cor;
    }

    /** Define o nome da cor do item na compra. */
    public function setCor($cor) {
        $this->cor = $cor;
        return $this;
    }

    /** Retorna a cor em hexadecimal (#rrggbb). */
    public function getHex() {
        return $this->hex;
    }

    /** Define a cor em hexadecimal (#rrggbb). */
    public function setHex($hex) {
        $this->hex = $hex;
        return $this;
    }

    /** Retorna o nome do tamanho do item na compra. */
    public function getTamanho() {
        return $this->tamanho;
    }

    /** Define o nome do tamanho do item na compra. */
    public function setTamanho($tamanho) {
        $this->tamanho = $tamanho;
        return $this;
    }

    /** Indica se a imagem é a capa do produto. */
    public function getCapa() {
        return $this->capa;
    }

    /** Define se a imagem é a capa do produto. */
    public function setCapa($capa) {
        $this->capa = $capa;
        return $this;
    }

    /** Retorna o preço cobrado (fotografia na compra). */
    public function getPreco() {
        return $this->preco;
    }

    /** Define o preço cobrado (fotografia na compra). */
    public function setPreco($preco) {
        $this->preco = $preco;
        return $this;
    }

    /** Retorna o preço sem promoção (fotografia na compra). */
    public function getPrecoNormal() {
        return $this->precoNormal;
    }

    /** Define o preço sem promoção (fotografia na compra). */
    public function setPrecoNormal($precoNormal) {
        $this->precoNormal = $precoNormal;
        return $this;
    }

    /** Retorna o custo (fotografia na compra). */
    public function getCusto() {
        return $this->custo;
    }

    /** Define o custo (fotografia na compra). */
    public function setCusto($custo) {
        $this->custo = $custo;
        return $this;
    }

    /** Define se o JSON inclui custo e margem (só no painel). */
    public function setComCusto($comCusto) {
        $this->comCusto = $comCusto;
        return $this;
    }

    /** Retorna a quantidade. */
    public function getQuantidade() {
        return $this->quantidade;
    }

    /** Define a quantidade. */
    public function setQuantidade($quantidade) {
        $this->quantidade = $quantidade;
        return $this;
    }

    /** Retorna o subtotal da linha (preço x quantidade). */
    public function getSubtotal() {
        return $this->subtotal;
    }

    /** Define o subtotal da linha (preço x quantidade). */
    public function setSubtotal($subtotal) {
        $this->subtotal = $subtotal;
        return $this;
    }

    /** Retorna o desconto de promoção. */
    public function getDescontoPromocao() {
        return $this->descontoPromocao;
    }

    /** Define o desconto de promoção. */
    public function setDescontoPromocao($descontoPromocao) {
        $this->descontoPromocao = $descontoPromocao;
        return $this;
    }

    /**
     * Custo unitário da fotografia em centavos, ou null se o produto não tinha custo.
     */
    public function getCustoCentavos() {
        if ($this->custo === null || $this->custo === "") {
            return null;
        }
        return Dinheiro::paraCentavos($this->custo);
    }

    /**
     * Margem unitária em centavos (preço cobrado menos o custo); null sem custo.
     */
    public function getMargemCentavos() {
        $custo = $this->getCustoCentavos();
        if ($custo === null) {
            return null;
        }
        return Dinheiro::paraCentavos($this->preco) - $custo;
    }

    /**
     * Margem da linha em centavos (margem unitária vezes a quantidade); null sem custo.
     */
    public function getMargemTotalCentavos() {
        $margem = $this->getMargemCentavos();
        if ($margem === null) {
            return null;
        }
        return $margem * (int) $this->quantidade;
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
     * subtotal, descontoPromocao}; preco é o cobrado e precoNormal o sem promoção, em reais.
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

        $json = [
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
            "subtotal" => Dinheiro::paraDecimal(Dinheiro::paraCentavos($this->subtotal)),
            "descontoPromocao" => Dinheiro::paraDecimal(Dinheiro::paraCentavos($this->descontoPromocao))
        ];
        // E54: só quando a avaliação foi carregada (detalhe do cliente): se o item pode ser avaliado e a avaliação dele.
        if ($this->avaliavel !== null) {
            $json["avaliavel"] = $this->avaliavel;
            $json["avaliacao"] = $this->avaliacao;
        }
        // Custo e margem só com setComCusto(true) (detalhe do pedido no painel); o cliente nunca recebe.
        if ($this->comCusto) {
            $custo = $this->getCustoCentavos();
            $margem = $this->getMargemCentavos();
            if ($custo !== null) {
                $custo = Dinheiro::paraDecimal($custo);
                $margem = Dinheiro::paraDecimal($margem);
            }
            $json["custo"] = $custo;
            $json["margem"] = $margem;
        }
        return $json;
    }

}
