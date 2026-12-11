<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Banner da vitrine (registro único): textos, tamanho e estilo das letras (px, negrito, itálico), cores do degradê de fundo,
 * altura mínima (px) e se aparece no catálogo.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ModelBanner implements JsonSerializable {

    const TAMANHO_ETIQUETA = 40;
    const TAMANHO_TITULO = 80;
    const TAMANHO_TEXTO = 200;

    const ALTURA_MINIMA = 100;
    const ALTURA_MAXIMA = 600;

    const FONTE_ETIQUETA_MINIMA = 9;
    const FONTE_ETIQUETA_MAXIMA = 24;
    const FONTE_TITULO_MINIMA = 20;
    const FONTE_TITULO_MAXIMA = 72;
    const FONTE_TEXTO_MINIMA = 12;
    const FONTE_TEXTO_MAXIMA = 32;

    // Cada cor do degradê pode seguir a cor principal da loja: percentual dela misturado com branco (0 a 100).
    const PERCENTUAL_MINIMO = 0;
    const PERCENTUAL_MAXIMO = 100;

    private $id;
    private $etiqueta;
    private $titulo;
    private $texto;
    private $exibir = 1;
    private $corInicial = "#ffe4d1";
    private $corFinal = "#ffdfeb";
    private $seguirInicial = 0;
    private $percentualInicial = 18;
    private $seguirFinal = 0;
    private $percentualFinal = 10;
    private $altura = 200;
    private $tamanhoEtiqueta = 11;
    private $tamanhoTitulo = 45;
    private $tamanhoTexto = 16;
    private $negritoEtiqueta = 1;
    private $negritoTitulo = 1;
    private $negritoTexto = 0;
    private $italicoEtiqueta = 0;
    private $italicoTitulo = 0;
    private $italicoTexto = 0;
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

    /** Etiqueta. */
    public function getEtiqueta() {
        return $this->etiqueta;
    }

    /** Define a etiqueta. */
    public function setEtiqueta($etiqueta) {
        $this->etiqueta = $etiqueta;
        return $this;
    }

    /** Título do banner. */
    public function getTitulo() {
        return $this->titulo;
    }

    /** Define o título. */
    public function setTitulo($titulo) {
        $this->titulo = $titulo;
        return $this;
    }

    /** Texto do banner. */
    public function getTexto() {
        return $this->texto;
    }

    /** Define o texto. */
    public function setTexto($texto) {
        $this->texto = $texto;
        return $this;
    }

    /** Indica se deve ser exibido. */
    public function getExibir() {
        return $this->exibir;
    }

    /** Define se deve ser exibido. */
    public function setExibir($exibir) {
        $this->exibir = $exibir;
        return $this;
    }

    /** Cor inicial do degradê (#rrggbb). */
    public function getCorInicial() {
        return $this->corInicial;
    }

    /** Define a cor inicial do degradê. */
    public function setCorInicial($corInicial) {
        $this->corInicial = $corInicial;
        return $this;
    }

    /** Cor final do degradê (#rrggbb). */
    public function getCorFinal() {
        return $this->corFinal;
    }

    /** Define a cor final do degradê. */
    public function setCorFinal($corFinal) {
        $this->corFinal = $corFinal;
        return $this;
    }

    /** Indica se a cor inicial segue a cor principal. */
    public function getSeguirInicial() {
        return $this->seguirInicial;
    }

    /** Define se a cor inicial segue a cor principal. */
    public function setSeguirInicial($seguirInicial) {
        $this->seguirInicial = $seguirInicial;
        return $this;
    }

    /** Percentual de branco misturado à cor inicial. */
    public function getPercentualInicial() {
        return $this->percentualInicial;
    }

    /** Define o percentual de branco na cor inicial. */
    public function setPercentualInicial($percentualInicial) {
        $this->percentualInicial = $percentualInicial;
        return $this;
    }

    /** Indica se a cor final segue a cor principal. */
    public function getSeguirFinal() {
        return $this->seguirFinal;
    }

    /** Define se a cor final segue a cor principal. */
    public function setSeguirFinal($seguirFinal) {
        $this->seguirFinal = $seguirFinal;
        return $this;
    }

    /** Percentual de branco misturado à cor final. */
    public function getPercentualFinal() {
        return $this->percentualFinal;
    }

    /** Define o percentual de branco na cor final. */
    public function setPercentualFinal($percentualFinal) {
        $this->percentualFinal = $percentualFinal;
        return $this;
    }

    /** Altura. */
    public function getAltura() {
        return $this->altura;
    }

    /** Define a altura. */
    public function setAltura($altura) {
        $this->altura = $altura;
        return $this;
    }

    /** Tamanho da fonte da etiqueta. */
    public function getTamanhoEtiqueta() {
        return $this->tamanhoEtiqueta;
    }

    /** Define o tamanho da etiqueta. */
    public function setTamanhoEtiqueta($tamanhoEtiqueta) {
        $this->tamanhoEtiqueta = $tamanhoEtiqueta;
        return $this;
    }

    /** Tamanho da fonte do título. */
    public function getTamanhoTitulo() {
        return $this->tamanhoTitulo;
    }

    /** Define o tamanho do título. */
    public function setTamanhoTitulo($tamanhoTitulo) {
        $this->tamanhoTitulo = $tamanhoTitulo;
        return $this;
    }

    /** Tamanho da fonte do texto. */
    public function getTamanhoTexto() {
        return $this->tamanhoTexto;
    }

    /** Define o tamanho do texto. */
    public function setTamanhoTexto($tamanhoTexto) {
        $this->tamanhoTexto = $tamanhoTexto;
        return $this;
    }

    /** Indica se a etiqueta é em negrito. */
    public function getNegritoEtiqueta() {
        return $this->negritoEtiqueta;
    }

    /** Define o negrito da etiqueta. */
    public function setNegritoEtiqueta($negritoEtiqueta) {
        $this->negritoEtiqueta = $negritoEtiqueta;
        return $this;
    }

    /** Indica se o título é em negrito. */
    public function getNegritoTitulo() {
        return $this->negritoTitulo;
    }

    /** Define o negrito do título. */
    public function setNegritoTitulo($negritoTitulo) {
        $this->negritoTitulo = $negritoTitulo;
        return $this;
    }

    /** Indica se o texto é em negrito. */
    public function getNegritoTexto() {
        return $this->negritoTexto;
    }

    /** Define o negrito do texto. */
    public function setNegritoTexto($negritoTexto) {
        $this->negritoTexto = $negritoTexto;
        return $this;
    }

    /** Indica se a etiqueta é em itálico. */
    public function getItalicoEtiqueta() {
        return $this->italicoEtiqueta;
    }

    /** Define o itálico da etiqueta. */
    public function setItalicoEtiqueta($italicoEtiqueta) {
        $this->italicoEtiqueta = $italicoEtiqueta;
        return $this;
    }

    /** Indica se o título é em itálico. */
    public function getItalicoTitulo() {
        return $this->italicoTitulo;
    }

    /** Define o itálico do título. */
    public function setItalicoTitulo($italicoTitulo) {
        $this->italicoTitulo = $italicoTitulo;
        return $this;
    }

    /** Indica se o texto é em itálico. */
    public function getItalicoTexto() {
        return $this->italicoTexto;
    }

    /** Define o itálico do texto. */
    public function setItalicoTexto($italicoTexto) {
        $this->italicoTexto = $italicoTexto;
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

    /**
     * Só o valor numérico 1 mostra o banner na vitrine.
     */
    public function isExibir() {
        return $this->isLigado($this->exibir);
    }

    /**
     * Converte as colunas 0/1 (negrito, itálico) em booleano; só o valor numérico 1 é verdadeiro.
     */
    private function isLigado($valor) {
        return is_numeric($valor) && (int) $valor === 1;
    }

    /**
     * Formato da API: {id, etiqueta, titulo, texto, exibir, corInicial, corFinal, seguir/percentual Inicial e Final, altura, tamanho<Campo>, negrito<Campo>, italico<Campo>}.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "id" => (int) $this->id,
            "etiqueta" => $this->etiqueta,
            "titulo" => $this->titulo,
            "texto" => $this->texto,
            "exibir" => $this->isExibir(),
            "corInicial" => $this->corInicial,
            "corFinal" => $this->corFinal,
            "seguirInicial" => $this->isLigado($this->seguirInicial),
            "percentualInicial" => (float) $this->percentualInicial,
            "seguirFinal" => $this->isLigado($this->seguirFinal),
            "percentualFinal" => (float) $this->percentualFinal,
            "altura" => (int) $this->altura,
            "tamanhoEtiqueta" => (int) $this->tamanhoEtiqueta,
            "tamanhoTitulo" => (int) $this->tamanhoTitulo,
            "tamanhoTexto" => (int) $this->tamanhoTexto,
            "negritoEtiqueta" => $this->isLigado($this->negritoEtiqueta),
            "negritoTitulo" => $this->isLigado($this->negritoTitulo),
            "negritoTexto" => $this->isLigado($this->negritoTexto),
            "italicoEtiqueta" => $this->isLigado($this->italicoEtiqueta),
            "italicoTitulo" => $this->isLigado($this->italicoTitulo),
            "italicoTexto" => $this->isLigado($this->italicoTexto)
        ];
    }

}
