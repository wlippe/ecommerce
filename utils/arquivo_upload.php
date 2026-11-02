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

    public function getNomeOriginal() {
        return $this->nomeOriginal;
    }

    public function setNomeOriginal($nomeOriginal) {
        $this->nomeOriginal = $nomeOriginal;
        return $this;
    }

    public function getCaminhoTemporario() {
        return $this->caminhoTemporario;
    }

    public function setCaminhoTemporario($caminhoTemporario) {
        $this->caminhoTemporario = $caminhoTemporario;
        return $this;
    }

    public function getTamanho() {
        return $this->tamanho;
    }

    public function setTamanho($tamanho) {
        $this->tamanho = $tamanho;
        return $this;
    }

    public function getCodigoErro() {
        return $this->codigoErro;
    }

    public function setCodigoErro($codigoErro) {
        $this->codigoErro = $codigoErro;
        return $this;
    }

    /**
     * Indica se o PHP recebeu o arquivo sem erro e ele veio de fato de um upload HTTP.
     */
    public function isRecebido() {
        return (int) $this->codigoErro === UPLOAD_ERR_OK && is_uploaded_file((string) $this->caminhoTemporario);
    }

}
