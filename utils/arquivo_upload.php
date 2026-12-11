<?php

namespace Utils;

/**
 * Um arquivo recebido no upload ($_FILES), já normalizado pelo HttpRequest.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ArquivoUpload {

    private $nomeOriginal;
    private $caminhoTemporario;
    private $tamanho;
    private $codigoErro;

    /** Devolve o nome do arquivo no computador do usuário. */
    public function getNomeOriginal() {
        return $this->nomeOriginal;
    }

    /** Define o nome do arquivo no computador do usuário e devolve o próprio objeto. */
    public function setNomeOriginal($nomeOriginal) {
        $this->nomeOriginal = $nomeOriginal;
        return $this;
    }

    /** Devolve o caminho do arquivo temporário no servidor. */
    public function getCaminhoTemporario() {
        return $this->caminhoTemporario;
    }

    /** Define o caminho do arquivo temporário no servidor e devolve o próprio objeto. */
    public function setCaminhoTemporario($caminhoTemporario) {
        $this->caminhoTemporario = $caminhoTemporario;
        return $this;
    }

    /** Devolve o tamanho em bytes. */
    public function getTamanho() {
        return $this->tamanho;
    }

    /** Define o tamanho em bytes e devolve o próprio objeto. */
    public function setTamanho($tamanho) {
        $this->tamanho = $tamanho;
        return $this;
    }

    /** Devolve o código de erro do upload do PHP. */
    public function getCodigoErro() {
        return $this->codigoErro;
    }

    /** Define o código de erro do upload do PHP e devolve o próprio objeto. */
    public function setCodigoErro($codigoErro) {
        $this->codigoErro = $codigoErro;
        return $this;
    }

    /**
     * Indica se o PHP recusou o arquivo por passar do limite (upload_max_filesize).
     */
    public function isTamanhoExcedido() {
        $codigo = (int) $this->codigoErro;
        return $codigo === UPLOAD_ERR_INI_SIZE || $codigo === UPLOAD_ERR_FORM_SIZE;
    }

    /**
     * Indica se o PHP recebeu o arquivo sem erro e ele veio de fato de um upload HTTP.
     */
    public function isRecebido() {
        return (int) $this->codigoErro === UPLOAD_ERR_OK && is_uploaded_file((string) $this->caminhoTemporario);
    }

}
