<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Seção da home da loja: um bloco de produtos acima da lista do catálogo. O tipo diz quais produtos entram (novidades, ofertas,
 * mais vendidos ou escolha manual); a seção do tipo manual guarda os produtos em ModelDestaque.
 * @author Walter Felipe Bachmann
 * @since 29/11/2026
 */
class ModelSecao implements JsonSerializable {

    const TIPO_NOVIDADES = 1;
    const TIPO_OFERTAS = 2;
    const TIPO_MAIS_VENDIDOS = 3;
    const TIPO_MANUAL = 4;
    const TIPOS = [
        self::TIPO_NOVIDADES => "Novidades",
        self::TIPO_OFERTAS => "Ofertas",
        self::TIPO_MAIS_VENDIDOS => "Mais vendidos",
        self::TIPO_MANUAL => "Escolha manual"
    ];
    const TAMANHO_TITULO = 60;
    const LIMITE_MINIMO = 1;
    const LIMITE_MAXIMO = 20;
    const LIMITE_PADRAO = 8;
    // Máximo de seções e de produtos escolhidos à mão (a lista do painel não é paginada).
    const MAXIMO_SECOES = 20;
    const MAXIMO_DESTAQUES = 50;
    // Janela das vendas que contam para "mais vendidos".
    const DIAS_MAIS_VENDIDOS = 90;
    // Quantos produtos candidatos se buscam por seção antes de tirar os sem disponível e cortar no limite.
    const CANDIDATOS = 100;

    private $id;
    private $titulo;
    private $tipo = self::TIPO_NOVIDADES;
    private $ordem = 0;
    private $ativo = 1;
    private $limite = self::LIMITE_PADRAO;
    private $criadoEm;
    private $atualizadoEm;
    private $produtos;
    private $idsProdutos;

    /** Id da seção. */
    public function getId() {
        return $this->id;
    }

    /** Define o id da seção. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Título da seção na home. */
    public function getTitulo() {
        return $this->titulo;
    }

    /** Define o título da seção na home. */
    public function setTitulo($titulo) {
        $this->titulo = $titulo;
        return $this;
    }

    /** Tipo da seção (TIPO_*). */
    public function getTipo() {
        return $this->tipo;
    }

    /** Define o tipo da seção (TIPO_*). */
    public function setTipo($tipo) {
        $this->tipo = $tipo;
        return $this;
    }

    /** Posição da seção na home (menor primeiro). */
    public function getOrdem() {
        return $this->ordem;
    }

    /** Define a posição da seção na home (menor primeiro). */
    public function setOrdem($ordem) {
        $this->ordem = $ordem;
        return $this;
    }

    /** Indica se a seção aparece na loja (1) ou não (0). */
    public function getAtivo() {
        return $this->ativo;
    }

    /** Define se a seção aparece na loja (1) ou não (0). */
    public function setAtivo($ativo) {
        $this->ativo = $ativo;
        return $this;
    }

    /** Seção exibida na loja (ativo = 1). */
    public function isAtivo() {
        return (int) $this->ativo === 1;
    }

    /** Máximo de produtos mostrados na seção. */
    public function getLimite() {
        return $this->limite;
    }

    /** Define o máximo de produtos mostrados na seção. */
    public function setLimite($limite) {
        $this->limite = $limite;
        return $this;
    }

    /** Data e hora de criação do registro. */
    public function getCriadoEm() {
        return $this->criadoEm;
    }

    /** Define a data e hora de criação do registro. */
    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    /** Data e hora da última alteração do registro. */
    public function getAtualizadoEm() {
        return $this->atualizadoEm;
    }

    /** Define a data e hora da última alteração do registro. */
    public function setAtualizadoEm($atualizadoEm) {
        $this->atualizadoEm = $atualizadoEm;
        return $this;
    }

    /** Produtos da seção no formato do catálogo (só na leitura pública). */
    public function getProdutos() {
        return $this->produtos;
    }

    /** Define os produtos da seção no formato do catálogo (só na leitura pública). */
    public function setProdutos($produtos) {
        $this->produtos = $produtos;
        return $this;
    }

    /** Ids dos produtos destacados, em ordem (só no painel). */
    public function getIdsProdutos() {
        return $this->idsProdutos;
    }

    /** Define os ids dos produtos destacados, em ordem (só no painel). */
    public function setIdsProdutos($idsProdutos) {
        $this->idsProdutos = $idsProdutos;
        return $this;
    }

    /** Seção do tipo manual (produtos escolhidos à mão). */
    public function isManual() {
        return (int) $this->tipo === self::TIPO_MANUAL;
    }

    /** Confere se o tipo é uma das constantes TIPO_*. */
    public static function isTipoValido($tipo) {
        return $tipo !== null && isset(self::TIPOS[$tipo]);
    }

    /** Texto do tipo da seção (vazio se desconhecido). */
    public function getTipoDescricao() {
        if (isset(self::TIPOS[(int) $this->tipo])) {
            return self::TIPOS[(int) $this->tipo];
        }
        return "";
    }

    /**
     * Formato da API. Os relacionamentos null não saem: "produtos" (os produtos da seção, no formato do catálogo) só na leitura pública
     * e "idsProdutos" (os destaques, em ordem) só no painel.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $dados = [
            "id" => (int) $this->id,
            "titulo" => $this->titulo,
            "tipo" => (int) $this->tipo,
            "tipoDescricao" => $this->getTipoDescricao(),
            "ordem" => (int) $this->ordem,
            "ativo" => $this->isAtivo(),
            "limite" => (int) $this->limite,
            "atualizadoEm" => $this->atualizadoEm
        ];
        if ($this->produtos !== null) {
            $dados["produtos"] = $this->produtos;
        }
        if ($this->idsProdutos !== null) {
            $dados["idsProdutos"] = $this->idsProdutos;
        }
        return $dados;
    }

}
