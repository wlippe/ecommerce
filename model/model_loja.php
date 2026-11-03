<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Dados da loja (registro único): nome, localização, logo, cor principal e filtros exibidos no catálogo.
 * Usados no topo, rodapé, títulos, e-mails e na vitrine.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ModelLoja implements JsonSerializable {

    const NOME_PADRAO = "Incantum";
    const COR_PADRAO = "#e8620f";
    const PASTA_LOGO = "/public/uploads/logo";

    const TAMANHO_NOME = 40;
    const TAMANHO_LOCALIZACAO = 60;

    private $id;
    private $nome = self::NOME_PADRAO;
    private $localizacao;
    private $logo;
    private $corPrincipal = self::COR_PADRAO;
    private $filtroBusca = 1;
    private $filtroTamanho = 1;
    private $filtroModelo = 0;
    private $filtroCor = 0;
    private $atualizadoEm;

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

    public function getLocalizacao() {
        return $this->localizacao;
    }

    public function setLocalizacao($localizacao) {
        $this->localizacao = $localizacao;
        return $this;
    }

    public function getLogo() {
        return $this->logo;
    }

    public function setLogo($logo) {
        $this->logo = $logo;
        return $this;
    }

    public function getCorPrincipal() {
        return $this->corPrincipal;
    }

    public function setCorPrincipal($corPrincipal) {
        $this->corPrincipal = $corPrincipal;
        return $this;
    }

    public function getFiltroBusca() {
        return $this->filtroBusca;
    }

    public function setFiltroBusca($filtroBusca) {
        $this->filtroBusca = $filtroBusca;
        return $this;
    }

    public function getFiltroTamanho() {
        return $this->filtroTamanho;
    }

    public function setFiltroTamanho($filtroTamanho) {
        $this->filtroTamanho = $filtroTamanho;
        return $this;
    }

    public function getFiltroModelo() {
        return $this->filtroModelo;
    }

    public function setFiltroModelo($filtroModelo) {
        $this->filtroModelo = $filtroModelo;
        return $this;
    }

    public function getFiltroCor() {
        return $this->filtroCor;
    }

    public function setFiltroCor($filtroCor) {
        $this->filtroCor = $filtroCor;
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
     * Endereço público da logo ("/public/uploads/logo/<arquivo>"), ou null sem logo.
     */
    public function getUrlLogo() {
        if ($this->logo === null || $this->logo === "") {
            return null;
        }
        return self::PASTA_LOGO . "/" . basename($this->logo);
    }

    /**
     * Marca usada quando não há logo: as duas primeiras letras do nome e um ponto ("In.").
     */
    public function getSigla() {
        return mb_substr((string) $this->nome, 0, 2) . ".";
    }

    /**
     * Cor principal válida (#rrggbb); qualquer outro valor volta para a cor padrão.
     */
    public function getCorSegura() {
        if (is_string($this->corPrincipal) && preg_match("/^#[0-9a-fA-F]{6}$/", $this->corPrincipal) === 1) {
            return strtolower($this->corPrincipal);
        }
        return self::COR_PADRAO;
    }

    /**
     * Regra CSS que troca a cor principal da página (variáveis do base.css), escrita pela view antes do primeiro desenho.
     */
    public function getCss() {
        $cor = $this->getCorSegura();
        $rgb = hexdec(substr($cor, 1, 2)) . ", " . hexdec(substr($cor, 3, 2)) . ", " . hexdec(substr($cor, 5, 2));
        return ":root { --orange-d: " . $cor . "; --orange-rgb: " . $rgb . "; }";
    }

    /**
     * Converte as colunas 0/1 dos filtros em booleano; só o valor numérico 1 é verdadeiro.
     */
    private function isLigado($valor) {
        return is_numeric($valor) && (int) $valor === 1;
    }

    /**
     * Filtros visíveis no catálogo, separados por vírgula ("busca,tamanho"), para a meta "loja" das views.
     */
    public function getFiltrosVisiveis() {
        $filtros = [];
        if ($this->isLigado($this->filtroBusca)) {
            $filtros[] = "busca";
        }
        if ($this->isLigado($this->filtroTamanho)) {
            $filtros[] = "tamanho";
        }
        if ($this->isLigado($this->filtroModelo)) {
            $filtros[] = "modelo";
        }
        if ($this->isLigado($this->filtroCor)) {
            $filtros[] = "cor";
        }
        return implode(",", $filtros);
    }

    /**
     * Formato da API: {id, nome, sigla, localizacao, logo (endereço ou null), corPrincipal, filtroBusca, filtroTamanho,
     * filtroModelo, filtroCor}.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "id" => (int) $this->id,
            "nome" => $this->nome,
            "sigla" => $this->getSigla(),
            "localizacao" => $this->localizacao,
            "logo" => $this->getUrlLogo(),
            "corPrincipal" => $this->getCorSegura(),
            "filtroBusca" => $this->isLigado($this->filtroBusca),
            "filtroTamanho" => $this->isLigado($this->filtroTamanho),
            "filtroModelo" => $this->isLigado($this->filtroModelo),
            "filtroCor" => $this->isLigado($this->filtroCor)
        ];
    }

}
