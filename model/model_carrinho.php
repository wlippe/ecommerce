<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\Criptografia;
use Utils\Dinheiro;

/**
 * Item do carrinho. Do visitante: chave é o hash SHA-256 do token guardado no cookie do navegador (o token não vai ao banco).
 * Do cliente logado: idUsuario preenchido e chave nula (o carrinho fica na conta). Exatamente um dos dois existe.
 * variacao é relacionamento (com produto, cor e tamanho) carregado por PersistenciaCarrinho::carregarRelacionamentos.
 * @author Walter Felipe Bachmann
 * @since 07/11/2026
 */
class ModelCarrinho implements JsonSerializable {

    const MINUTOS_COOKIE = 43200;
    const BYTES_TOKEN = 32;
    const LIMITE_ITENS = 30;

    private $id;
    private $chave;
    private $idUsuario;
    private $idVariacao;
    private $quantidade = 1;
    private $criadoEm;
    private $atualizadoEm;

    // Relacionamento: não é coluna, a persistência não grava.
    private $variacao = null;
    // Não são colunas (E53): o desconto da promoção automática nesta linha (centavos) e o nome da promoção; ModelDesconto::calcular grava.
    private $promocaoCentavos = 0;
    private $promocao = null;

    /** Id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Chave. */
    public function getChave() {
        return $this->chave;
    }

    /** Define a chave. */
    public function setChave($chave) {
        $this->chave = $chave;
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

    /** Id da variação (cor e tamanho). */
    public function getIdVariacao() {
        return $this->idVariacao;
    }

    /** Define o id da variação. */
    public function setIdVariacao($idVariacao) {
        $this->idVariacao = $idVariacao;
        return $this;
    }

    /** Quantidade. */
    public function getQuantidade() {
        return $this->quantidade;
    }

    /** Define a quantidade. */
    public function setQuantidade($quantidade) {
        $this->quantidade = $quantidade;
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

    /** Variação. */
    public function getVariacao() {
        return $this->variacao;
    }

    /** Define a variação. */
    public function setVariacao($variacao) {
        $this->variacao = $variacao;
        return $this;
    }

    /** Desconto de promoção da linha em centavos. */
    public function getPromocaoCentavos() {
        return $this->promocaoCentavos;
    }

    /** Guarda o desconto de promoção da linha em centavos. */
    public function setPromocaoCentavos($promocaoCentavos) {
        $this->promocaoCentavos = (int) $promocaoCentavos;
        return $this;
    }

    /** Promoção. */
    public function getPromocao() {
        return $this->promocao;
    }

    /** Define a promoção. */
    public function setPromocao($promocao) {
        $this->promocao = $promocao;
        return $this;
    }

    /**
     * Categoria do produto (para as promoções automáticas); null sem produto carregado ou sem categoria.
     */
    public function getIdCategoria() {
        $produto = $this->getProduto();
        if ($produto === null || $produto->getIdCategoria() === null) {
            return null;
        }
        return (int) $produto->getIdCategoria();
    }

    /**
     * Token do cookie no formato esperado (só hexadecimal, tamanho exato); o resto vira carrinho vazio.
     */
    public static function isTokenValido($token) {
        $tamanho = self::BYTES_TOKEN * 2;
        return is_string($token) && preg_match("/^[0-9a-f]{" . $tamanho . "}$/", $token) === 1;
    }

    /** Gera o token aleatório do cookie da sacola. */
    public static function gerarToken() {
        return Criptografia::gerarToken(self::BYTES_TOKEN);
    }

    /**
     * Chave gravada no banco a partir do token do cookie.
     */
    public static function getChavePorToken($token) {
        return Criptografia::hashToken($token);
    }

    /** Produto da variação carregada; null se não carregada. */
    public function getProduto() {
        if ($this->variacao === null) {
            return null;
        }
        return $this->variacao->getProduto();
    }

    /**
     * Unidades que podem ser compradas agora: o disponível da variação (físico menos as reservas ativas), ou 0 se o produto
     * não está publicado.
     */
    public function getEstoqueDisponivel() {
        $produto = $this->getProduto();
        if ($produto === null || !$produto->isPublicado()) {
            return 0;
        }
        return $this->variacao->getDisponivel();
    }

    /**
     * O item pode ser comprado na quantidade escolhida (produto publicado e estoque suficiente).
     */
    public function isDisponivel() {
        return (int) $this->quantidade >= 1 && (int) $this->quantidade <= $this->getEstoqueDisponivel();
    }

    /**
     * Preço unitário em centavos, sempre do produto (promocional se houver); 0 sem produto carregado.
     */
    public function getPrecoCentavos() {
        $produto = $this->getProduto();
        if ($produto === null) {
            return 0;
        }
        return (int) $produto->getPrecoEfetivoCentavos();
    }

    /** Preço cobrado vezes a quantidade, em centavos. */
    public function getSubtotalCentavos() {
        return Dinheiro::multiplicar($this->getPrecoCentavos(), $this->quantidade);
    }

    /**
     * Preço normal unitário em centavos (sem a promoção); 0 sem produto carregado.
     */
    public function getPrecoNormalCentavos() {
        $produto = $this->getProduto();
        if ($produto === null) {
            return 0;
        }
        return (int) $produto->getPrecoCentavos();
    }

    /** Preço normal vezes a quantidade, em centavos. */
    public function getSubtotalNormalCentavos() {
        return Dinheiro::multiplicar($this->getPrecoNormalCentavos(), $this->quantidade);
    }

    /**
     * Quanto a promoção desconta na linha (preço normal menos o cobrado, vezes a quantidade); 0 sem promoção.
     */
    public function getEconomiaCentavos() {
        $economia = $this->getSubtotalNormalCentavos() - $this->getSubtotalCentavos();
        if ($economia < 0) {
            return 0;
        }
        return $economia;
    }

    /**
     * Formato da API da tela do carrinho: valores em reais calculados em centavos; preco é o cobrado e estoque o máximo
     * comprável; descontoPromocao não entra no subtotal.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $produto = $this->getProduto();
        $idProduto = null;
        $nome = null;
        $capa = null;
        if ($produto !== null) {
            $idProduto = (int) $produto->getId();
            $nome = $produto->getNome();
            $capa = $produto->getUrlCapa();
        }

        $cor = null;
        $tamanho = null;
        if ($this->variacao !== null) {
            $cor = $this->variacao->getCor();
        }
        if ($this->variacao !== null && $this->variacao->getTamanho() !== null) {
            $tamanho = $this->variacao->getTamanho()->getNome();
        }

        return [
            "idVariacao" => (int) $this->idVariacao,
            "idProduto" => $idProduto,
            "nome" => $nome,
            "capa" => $capa,
            "cor" => $cor,
            "tamanho" => $tamanho,
            "quantidade" => (int) $this->quantidade,
            "preco" => Dinheiro::paraDecimal($this->getPrecoCentavos()),
            "subtotal" => Dinheiro::paraDecimal($this->getSubtotalCentavos()),
            "precoNormal" => Dinheiro::paraDecimal($this->getPrecoNormalCentavos()),
            "subtotalNormal" => Dinheiro::paraDecimal($this->getSubtotalNormalCentavos()),
            "economia" => Dinheiro::paraDecimal($this->getEconomiaCentavos()),
            "descontoPromocao" => Dinheiro::paraDecimal($this->promocaoCentavos),
            "promocao" => $this->promocao,
            "estoque" => $this->getEstoqueDisponivel(),
            "disponivel" => $this->isDisponivel()
        ];
    }

}
