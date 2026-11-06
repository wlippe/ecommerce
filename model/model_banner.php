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

    public function getId() {
        return $this->id;
    }

    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    public function getEtiqueta() {
        return $this->etiqueta;
    }

    public function setEtiqueta($etiqueta) {
        $this->etiqueta = $etiqueta;
        return $this;
    }

    public function getTitulo() {
        return $this->titulo;
    }

    public function setTitulo($titulo) {
        $this->titulo = $titulo;
        return $this;
    }

    public function getTexto() {
        return $this->texto;
    }

    public function setTexto($texto) {
        $this->texto = $texto;
        return $this;
    }

    public function getExibir() {
        return $this->exibir;
    }

    public function setExibir($exibir) {
        $this->exibir = $exibir;
        return $this;
    }

    public function getCorInicial() {
        return $this->corInicial;
    }

    public function setCorInicial($corInicial) {
        $this->corInicial = $corInicial;
        return $this;
    }

    public function getCorFinal() {
        return $this->corFinal;
    }

    public function setCorFinal($corFinal) {
        $this->corFinal = $corFinal;
        return $this;
    }

    public function getSeguirInicial() {
        return $this->seguirInicial;
    }

    public function setSeguirInicial($seguirInicial) {
        $this->seguirInicial = $seguirInicial;
        return $this;
    }

    public function getPercentualInicial() {
        return $this->percentualInicial;
    }

    public function setPercentualInicial($percentualInicial) {
        $this->percentualInicial = $percentualInicial;
        return $this;
    }

    public function getSeguirFinal() {
        return $this->seguirFinal;
    }

    public function setSeguirFinal($seguirFinal) {
        $this->seguirFinal = $seguirFinal;
        return $this;
    }

    public function getPercentualFinal() {
        return $this->percentualFinal;
    }

    public function setPercentualFinal($percentualFinal) {
        $this->percentualFinal = $percentualFinal;
        return $this;
    }

    public function getAltura() {
        return $this->altura;
    }

    public function setAltura($altura) {
        $this->altura = $altura;
        return $this;
    }

    public function getTamanhoEtiqueta() {
        return $this->tamanhoEtiqueta;
    }

    public function setTamanhoEtiqueta($tamanhoEtiqueta) {
        $this->tamanhoEtiqueta = $tamanhoEtiqueta;
        return $this;
    }

    public function getTamanhoTitulo() {
        return $this->tamanhoTitulo;
    }

    public function setTamanhoTitulo($tamanhoTitulo) {
        $this->tamanhoTitulo = $tamanhoTitulo;
        return $this;
    }

    public function getTamanhoTexto() {
        return $this->tamanhoTexto;
    }

    public function setTamanhoTexto($tamanhoTexto) {
        $this->tamanhoTexto = $tamanhoTexto;
        return $this;
    }

    public function getNegritoEtiqueta() {
        return $this->negritoEtiqueta;
    }

    public function setNegritoEtiqueta($negritoEtiqueta) {
        $this->negritoEtiqueta = $negritoEtiqueta;
        return $this;
    }

    public function getNegritoTitulo() {
        return $this->negritoTitulo;
    }

    public function setNegritoTitulo($negritoTitulo) {
        $this->negritoTitulo = $negritoTitulo;
        return $this;
    }

    public function getNegritoTexto() {
        return $this->negritoTexto;
    }

    public function setNegritoTexto($negritoTexto) {
        $this->negritoTexto = $negritoTexto;
        return $this;
    }

    public function getItalicoEtiqueta() {
        return $this->italicoEtiqueta;
    }

    public function setItalicoEtiqueta($italicoEtiqueta) {
        $this->italicoEtiqueta = $italicoEtiqueta;
        return $this;
    }

    public function getItalicoTitulo() {
        return $this->italicoTitulo;
    }

    public function setItalicoTitulo($italicoTitulo) {
        $this->italicoTitulo = $italicoTitulo;
        return $this;
    }

    public function getItalicoTexto() {
        return $this->italicoTexto;
    }

    public function setItalicoTexto($italicoTexto) {
        $this->italicoTexto = $italicoTexto;
        return $this;
    }

    public function getAtualizadoEm() {
        return $this->atualizadoEm;
    }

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
