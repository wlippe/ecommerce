<?php

namespace Model;

use Utils\Upload;

/**
 * Imagem do produto; o arquivo é o nome gerado no upload e a ordem 0 é a capa.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ModelImagem {

    const ORDEM_CAPA = 0;
    const PASTA = "/produto";

    private $id;
    private $idProduto;
    private $arquivo;
    private $ordem = self::ORDEM_CAPA;

    public function getId() {
        return $this->id;
    }

    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    public function getIdProduto() {
        return $this->idProduto;
    }

    public function setIdProduto($idProduto) {
        $this->idProduto = $idProduto;
        return $this;
    }

    public function getArquivo() {
        return $this->arquivo;
    }

    public function setArquivo($arquivo) {
        $this->arquivo = $arquivo;
        return $this;
    }

    public function getOrdem() {
        return $this->ordem;
    }

    public function setOrdem($ordem) {
        $this->ordem = $ordem;
        return $this;
    }

    public function isCapa() {
        return (int) $this->ordem === self::ORDEM_CAPA;
    }

    /**
     * Endereço público da imagem, na pasta de uploads do ambiente (produção ou desenvolvimento).
     */
    public function getUrl() {
        return Upload::getUrl(self::PASTA, $this->arquivo);
    }

}
