<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Foto de uma devolução (E45) ou de uma avaliação (E54, id_avaliacao): só o nome do arquivo gerado no servidor, guardado na pasta
 * privada (subpasta devolucao ou avaliacao). Sai no JSON apenas como o endereço da rota que confere quem pode ver (a da avaliação
 * aprovada é pública); o nome do arquivo nunca vai ao cliente.
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ModelFoto implements JsonSerializable {

    const SUBPASTA = "/devolucao";
    const ROTA = "/api/devolucoes/foto?id=";
    const SUBPASTA_AVALIACAO = "/avaliacao";
    const ROTA_AVALIACAO = "/api/avaliacoes/foto?id=";

    private $id;
    private $idDevolucao;
    private $idAvaliacao;
    private $arquivo;
    private $criadoEm;
    /** Retorna o id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Retorna o id da devolução a que pertence. */
    public function getIdDevolucao() {
        return $this->idDevolucao;
    }

    /** Define o id da devolução a que pertence. */
    public function setIdDevolucao($idDevolucao) {
        $this->idDevolucao = $idDevolucao;
        return $this;
    }

    /** Retorna o id da avaliação a que pertence. */
    public function getIdAvaliacao() {
        return $this->idAvaliacao;
    }

    /** Define o id da avaliação a que pertence. */
    public function setIdAvaliacao($idAvaliacao) {
        $this->idAvaliacao = $idAvaliacao;
        return $this;
    }

    /** Indica se a foto pertence a uma avaliação (e não a uma devolução). */
    public function isAvaliacao() {
        return $this->idAvaliacao !== null;
    }

    /** Retorna o nome do arquivo gravado no servidor. */
    public function getArquivo() {
        return $this->arquivo;
    }

    /** Define o nome do arquivo gravado no servidor. */
    public function setArquivo($arquivo) {
        $this->arquivo = $arquivo;
        return $this;
    }

    /** Retorna a data e hora de criação (AAAA-MM-DD HH:MM:SS). */
    public function getCriadoEm() {
        return $this->criadoEm;
    }

    /** Define a data e hora de criação (AAAA-MM-DD HH:MM:SS). */
    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    /** Só o id e a URL da rota que serve a imagem; nunca o nome do arquivo. */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        if ($this->isAvaliacao()) {
            return ["id" => (int) $this->id, "url" => self::ROTA_AVALIACAO . (int) $this->id];
        }
        return ["id" => (int) $this->id, "url" => self::ROTA . (int) $this->id];
    }

}
