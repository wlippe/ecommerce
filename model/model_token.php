<?php

namespace Model;

use Utils\Criptografia;

/**
 * Token de acesso do usuário: "Manter conectado" (cookie) ou link enviado por e-mail (redefinição de senha ou confirmação do e-mail).
 * O token entregue ao usuário é seletor (busca no banco) + validador; no banco fica só o hash do validador.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ModelToken {

    const TIPO_CONECTADO = 1;
    const TIPO_SENHA = 2;
    const TIPO_VERIFICACAO = 3;
    const MINUTOS_CONECTADO = 43200;
    const MINUTOS_TROCA_CONECTADO = 1;
    const MINUTOS_SENHA = 60;
    const MINUTOS_REENVIO_SENHA = 5;
    const MINUTOS_VERIFICACAO = 1440;
    const MINUTOS_REENVIO_VERIFICACAO = 5;
    const BYTES_SELETOR = 12;
    const BYTES_VALIDADOR = 32;

    private $id;
    private $idUsuario;
    private $tipo;
    private $seletor;
    private $validador;
    private $expiraEm;
    private $criadoEm;

    public function getId() {
        return $this->id;
    }

    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    public function getIdUsuario() {
        return $this->idUsuario;
    }

    public function setIdUsuario($idUsuario) {
        $this->idUsuario = $idUsuario;
        return $this;
    }

    public function getTipo() {
        return $this->tipo;
    }

    public function setTipo($tipo) {
        $this->tipo = $tipo;
        return $this;
    }

    public function getSeletor() {
        return $this->seletor;
    }

    public function setSeletor($seletor) {
        $this->seletor = $seletor;
        return $this;
    }

    public function getValidador() {
        return $this->validador;
    }

    public function setValidador($validador) {
        $this->validador = $validador;
        return $this;
    }

    public function getExpiraEm() {
        return $this->expiraEm;
    }

    public function setExpiraEm($expiraEm) {
        $this->expiraEm = $expiraEm;
        return $this;
    }

    public function getCriadoEm() {
        return $this->criadoEm;
    }

    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    /**
     * Gera seletor e validador aleatórios, guarda só o hash do validador e devolve o token para o usuário.
     */
    public function gerarTokenPublico() {
        $seletor = Criptografia::gerarToken(self::BYTES_SELETOR);
        $validador = Criptografia::gerarToken(self::BYTES_VALIDADOR);
        $this->seletor = $seletor;
        $this->validador = Criptografia::hashToken($validador);
        return $seletor . $validador;
    }

    /**
     * Confere, em tempo constante, se o token recebido tem o validador deste registro.
     */
    public function isTokenPublicoValido($tokenPublico) {
        $validador = substr((string) $tokenPublico, self::BYTES_SELETOR * 2);
        return Criptografia::compararToken($this->validador, Criptografia::hashToken($validador));
    }

    /**
     * Token recebido no formato esperado (só hexadecimal, tamanho exato); o resto nem chega ao banco.
     */
    public static function isFormatoValido($tokenPublico) {
        $tamanho = (self::BYTES_SELETOR + self::BYTES_VALIDADOR) * 2;
        return is_string($tokenPublico) && preg_match("/^[0-9a-f]{" . $tamanho . "}$/", $tokenPublico) === 1;
    }

    public static function extrairSeletor($tokenPublico) {
        return substr((string) $tokenPublico, 0, self::BYTES_SELETOR * 2);
    }

}
