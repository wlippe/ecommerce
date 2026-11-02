<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Produto da vitrine: dados básicos e preços. Imagens e variações ficam em tabelas próprias e são
 * carregadas em categoria/variacoes/imagens por PersistenciaProduto::carregarRelacionamentos.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ModelProduto implements JsonSerializable {

    const STATUS_RASCUNHO = 0;
    const STATUS_PUBLICADO = 1;
    const STATUS_TEXTO_RASCUNHO = "rascunho";
    const STATUS_TEXTO_PUBLICADO = "ativo";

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

    // Relacionamentos: não são colunas, a persistência não grava.
    private $categoria = null;
    private $variacoes = [];
    private $imagens = [];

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

    public function getCategoria() {
        return $this->categoria;
    }

    public function setCategoria($categoria) {
        $this->categoria = $categoria;
        return $this;
    }

    public function getVariacoes() {
        return $this->variacoes;
    }

    public function setVariacoes($variacoes) {
        $this->variacoes = $variacoes;
        return $this;
    }

    public function getImagens() {
        return $this->imagens;
    }

    public function setImagens($imagens) {
        $this->imagens = $imagens;
        return $this;
    }

    public function isPublicado() {
        return (int) $this->status === self::STATUS_PUBLICADO;
    }

    /**
     * Converte o valor da tela ("ativo" / "rascunho") no status do banco; null se não reconhecer.
     */
    public static function getStatusPorTexto($texto) {
        if ($texto === self::STATUS_TEXTO_PUBLICADO) {
            return self::STATUS_PUBLICADO;
        }
        if ($texto === self::STATUS_TEXTO_RASCUNHO) {
            return self::STATUS_RASCUNHO;
        }
        return null;
    }

    /**
     * Status no formato usado pela tela: "ativo" ou "rascunho".
     */
    public function getStatusTexto() {
        if ($this->isPublicado()) {
            return self::STATUS_TEXTO_PUBLICADO;
        }
        return self::STATUS_TEXTO_RASCUNHO;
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

    /**
     * Soma das quantidades de todas as variações.
     */
    public function getEstoqueTotal() {
        $total = 0;
        foreach ($this->variacoes as $variacao) {
            $total += (int) $variacao->getQuantidade();
        }
        return $total;
    }

    /**
     * Nomes das cores das variações, sem repetir, na ordem em que aparecem.
     */
    public function getNomesCores() {
        $nomes = [];
        foreach ($this->variacoes as $variacao) {
            $cor = $variacao->getCor();
            if ($cor !== null && !in_array($cor->getNome(), $nomes, true)) {
                $nomes[] = $cor->getNome();
            }
        }
        return $nomes;
    }

    /**
     * Endereço da capa (primeira imagem), ou null se o produto não tem imagens.
     */
    public function getUrlCapa() {
        if (empty($this->imagens)) {
            return null;
        }
        return $this->imagens[0]->getUrl();
    }

    /**
     * Formato único da API, usado pelo painel e pelo catálogo.
     * colors traz o estoque por tamanho de cada cor: [{name, hex, stock: {"P": 3}}].
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $nomeCategoria = null;
        if ($this->categoria !== null) {
            $nomeCategoria = $this->categoria->getNome();
        }

        $promoPrice = null;
        if ($this->isPromocao()) {
            $promoPrice = (float) $this->precoPromocional;
        }

        $imagens = [];
        foreach ($this->imagens as $imagem) {
            $imagens[] = $imagem->getUrl();
        }

        return [
            "id" => (int) $this->id,
            "name" => $this->nome,
            "sku" => $this->sku,
            "category" => $nomeCategoria,
            "color" => implode(", ", $this->getNomesCores()),
            "price" => (float) $this->preco,
            "promoPrice" => $promoPrice,
            "status" => $this->getStatusTexto(),
            "stock" => $this->getEstoqueTotal(),
            "image" => $this->getUrlCapa(),
            "description" => $this->descricao,
            "colors" => $this->getCoresComEstoque(),
            "images" => $imagens
        ];
    }

    /**
     * Agrupa as variações por cor para o JSON: cada cor com o mapa tamanho => quantidade.
     */
    private function getCoresComEstoque() {
        $cores = [];
        foreach ($this->variacoes as $variacao) {
            $cor = $variacao->getCor();
            $tamanho = $variacao->getTamanho();
            if ($cor === null || $tamanho === null) {
                continue;
            }
            $chave = (int) $cor->getId();
            if (!isset($cores[$chave])) {
                $cores[$chave] = [
                    "name" => $cor->getNome(),
                    "hex" => $cor->getHex(),
                    "stock" => []
                ];
            }
            $cores[$chave]["stock"][$tamanho->getNome()] = (int) $variacao->getQuantidade();
        }

        $lista = [];
        foreach ($cores as $cor) {
            $cor["stock"] = (object) $cor["stock"];
            $lista[] = $cor;
        }
        return $lista;
    }

}
