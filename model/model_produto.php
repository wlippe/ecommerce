<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\Dinheiro;

/**
 * Produto da vitrine: dados básicos e preços. Imagens, variações e grade de tamanhos ficam em tabelas próprias e são
 * carregadas em modelagem/variacoes/imagens/tamanhos por PersistenciaProduto::carregarRelacionamentos.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ModelProduto implements JsonSerializable {

    const STATUS_RASCUNHO = 0;
    const STATUS_PUBLICADO = 1;
    // Arquivado: fora da loja (catálogo, sacola e pedido), mas continua no painel com pedidos e histórico.
    const STATUS_ARQUIVADO = 2;
    const STATUS_TEXTO_RASCUNHO = "rascunho";
    const STATUS_TEXTO_PUBLICADO = "ativo";
    const STATUS_TEXTO_ARQUIVADO = "arquivado";
    // Peso (kg) e medidas (cm) do produto embalado, para a cotação do frete; o padrão é uma camiseta dobrada.
    const PESO_PADRAO = "0.300";
    const ALTURA_PADRAO = 2;
    const LARGURA_PADRAO = 20;
    const COMPRIMENTO_PADRAO = 30;
    const PESO_MAXIMO = 30;
    const MEDIDA_MAXIMA = 100;

    private $id;
    private $nome;
    private $sku;
    private $idModelagem;
    private $preco;
    private $precoPromocional;
    private $status = self::STATUS_PUBLICADO;
    private $descricao;
    private $peso = self::PESO_PADRAO;
    private $altura = self::ALTURA_PADRAO;
    private $largura = self::LARGURA_PADRAO;
    private $comprimento = self::COMPRIMENTO_PADRAO;
    private $criadoEm;
    private $atualizadoEm;

    // Relacionamentos: não são colunas, a persistência não grava.
    private $modelagem = null;
    private $variacoes = [];
    private $imagens = [];
    // Grade: os tamanhos (ModelTamanho) que o produto tem, na ordem de exibição.
    private $tamanhos = [];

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

    public function getIdModelagem() {
        return $this->idModelagem;
    }

    public function setIdModelagem($idModelagem) {
        $this->idModelagem = $idModelagem;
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

    public function getPeso() {
        return $this->peso;
    }

    public function setPeso($peso) {
        $this->peso = $peso;
        return $this;
    }

    public function getAltura() {
        return $this->altura;
    }

    public function setAltura($altura) {
        $this->altura = $altura;
        return $this;
    }

    public function getLargura() {
        return $this->largura;
    }

    public function setLargura($largura) {
        $this->largura = $largura;
        return $this;
    }

    public function getComprimento() {
        return $this->comprimento;
    }

    public function setComprimento($comprimento) {
        $this->comprimento = $comprimento;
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

    public function getModelagem() {
        return $this->modelagem;
    }

    public function setModelagem($modelagem) {
        $this->modelagem = $modelagem;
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

    public function getTamanhos() {
        return $this->tamanhos;
    }

    public function setTamanhos($tamanhos) {
        $this->tamanhos = $tamanhos;
        return $this;
    }

    /**
     * Nomes dos tamanhos da grade, na ordem de exibição.
     */
    public function getNomesTamanhos() {
        $nomes = [];
        foreach ($this->tamanhos as $tamanho) {
            $nomes[] = $tamanho->getNome();
        }
        return $nomes;
    }

    public function isPublicado() {
        return (int) $this->status === self::STATUS_PUBLICADO;
    }

    public function isArquivado() {
        return (int) $this->status === self::STATUS_ARQUIVADO;
    }

    /**
     * Converte o valor da tela ("ativo" / "rascunho" / "arquivado") no status do banco; null se não reconhecer.
     */
    public static function getStatusPorTexto($texto) {
        if ($texto === self::STATUS_TEXTO_PUBLICADO) {
            return self::STATUS_PUBLICADO;
        }
        if ($texto === self::STATUS_TEXTO_RASCUNHO) {
            return self::STATUS_RASCUNHO;
        }
        if ($texto === self::STATUS_TEXTO_ARQUIVADO) {
            return self::STATUS_ARQUIVADO;
        }
        return null;
    }

    /**
     * Status no formato usado pela tela: "ativo", "rascunho" ou "arquivado".
     */
    public function getStatusTexto() {
        if ($this->isPublicado()) {
            return self::STATUS_TEXTO_PUBLICADO;
        }
        if ($this->isArquivado()) {
            return self::STATUS_TEXTO_ARQUIVADO;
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
     * Preço cobrado em centavos inteiros, lido do decimal do banco sem passar por float (contas da sacola).
     */
    public function getPrecoEfetivoCentavos() {
        if ($this->isPromocao()) {
            return Dinheiro::paraCentavos($this->precoPromocional);
        }
        return Dinheiro::paraCentavos($this->preco);
    }

    /**
     * Preço normal em centavos inteiros (o riscado da sacola quando há promoção).
     */
    public function getPrecoCentavos() {
        return Dinheiro::paraCentavos($this->preco);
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
     * Nome do arquivo da capa (primeira imagem), ou null: é o que o item do pedido guarda na fotografia.
     */
    public function getArquivoCapa() {
        if (empty($this->imagens)) {
            return null;
        }
        return $this->imagens[0]->getArquivo();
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
     * Recorte de preços para a auditoria (mapa campo => valor), com valores de duas casas; sem promoção, o promocional é null.
     */
    public function getRecortePrecoAuditoria() {
        $promocional = null;
        if ($this->isPromocao()) {
            $promocional = round((float) $this->precoPromocional, 2);
        }
        return [
            "preco" => round((float) $this->preco, 2),
            "precoPromocional" => $promocional
        ];
    }

    /**
     * Recorte da situação na vitrine ("ativo", "rascunho" ou "arquivado") para a auditoria.
     */
    public function getRecorteStatusAuditoria() {
        return ["status" => $this->getStatusTexto()];
    }

    /**
     * Formato único da API, usado pelo painel e pelo catálogo.
     * estoqueTotal é o físico (painel); cores traz, por tamanho de cada cor, o disponível para venda (físico menos as
     * reservas ativas) e o id da variação (usado pela sacola):
     * [{nome, hex, estoque: {"P": 3}, variacoes: {"P": 12}}]; tamanhos é a grade (["P", "M"]); peso em kg e medidas em cm.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $nomeModelagem = null;
        if ($this->modelagem !== null) {
            $nomeModelagem = $this->modelagem->getNome();
        }

        $precoPromocional = null;
        if ($this->isPromocao()) {
            $precoPromocional = (float) $this->precoPromocional;
        }

        $imagens = [];
        foreach ($this->imagens as $imagem) {
            $imagens[] = $imagem->getUrl();
        }

        return [
            "id" => (int) $this->id,
            "nome" => $this->nome,
            "sku" => $this->sku,
            "modelagem" => $nomeModelagem,
            "resumoCores" => implode(", ", $this->getNomesCores()),
            "preco" => (float) $this->preco,
            "precoPromocional" => $precoPromocional,
            "status" => $this->getStatusTexto(),
            "estoqueTotal" => $this->getEstoqueTotal(),
            "capa" => $this->getUrlCapa(),
            "descricao" => $this->descricao,
            "peso" => (float) $this->peso,
            "altura" => (int) $this->altura,
            "largura" => (int) $this->largura,
            "comprimento" => (int) $this->comprimento,
            "cores" => $this->getCoresComEstoque(),
            "tamanhos" => $this->getNomesTamanhos(),
            "imagens" => $imagens
        ];
    }

    /**
     * Agrupa as variações por cor para o JSON: cada cor com os mapas tamanho => disponível e tamanho => id da variação.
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
                    "nome" => $cor->getNome(),
                    "hex" => $cor->getHex(),
                    "estoque" => [],
                    "variacoes" => []
                ];
            }
            $cores[$chave]["estoque"][$tamanho->getNome()] = $variacao->getDisponivel();
            $cores[$chave]["variacoes"][$tamanho->getNome()] = (int) $variacao->getId();
        }

        $lista = [];
        foreach ($cores as $cor) {
            $cor["estoque"] = (object) $cor["estoque"];
            $cor["variacoes"] = (object) $cor["variacoes"];
            $lista[] = $cor;
        }
        return $lista;
    }

}
