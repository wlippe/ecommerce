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

    /** Retorna o id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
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

    /** Retorna o nome do arquivo gravado no servidor. */
    public function getArquivo() {
        return $this->arquivo;
    }

    /** Define o nome do arquivo gravado no servidor. */
    public function setArquivo($arquivo) {
        $this->arquivo = $arquivo;
        return $this;
    }

    /** Retorna a posição na lista (0 = capa). */
    public function getOrdem() {
        return $this->ordem;
    }

    /** Define a posição na lista (0 = capa). */
    public function setOrdem($ordem) {
        $this->ordem = $ordem;
        return $this;
    }

    /** Indica se é a imagem de capa (ordem 0). */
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
