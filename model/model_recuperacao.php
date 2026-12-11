<?php

namespace Model;

use Utils\Criptografia;

/**
 * Código de recuperação da verificação em duas etapas: uso único, para entrar sem o celular. São 10 por usuário, mostrados
 * uma vez só (XXXXX-XXXXX); no banco fica só o hash.
 * @author Walter Felipe Bachmann
 * @since 09/11/2026
 */
class ModelRecuperacao {

    const QUANTIDADE = 10;
    const TAMANHO = 10;
    // Sem I, O, 0 e 1, que se confundem ao copiar à mão.
    const ALFABETO = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789";

    private $id;
    private $idUsuario;
    private $codigo;
    private $criadoEm;

    /** Id do código de recuperação. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do código de recuperação. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Id do usuário dono do código. */
    public function getIdUsuario() {
        return $this->idUsuario;
    }

    /** Define o id do usuário dono do código. */
    public function setIdUsuario($idUsuario) {
        $this->idUsuario = $idUsuario;
        return $this;
    }

    /** Hash do código (SHA-256 do código normalizado; o código em si nunca é gravado). */
    public function getCodigo() {
        return $this->codigo;
    }

    /** Define o hash do código (SHA-256 do código normalizado; o código em si nunca é gravado). */
    public function setCodigo($codigo) {
        $this->codigo = $codigo;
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

    /**
     * Gera os 10 códigos novos em texto (para mostrar uma vez), no formato XXXXX-XXXXX.
     */
    public static function gerarCodigos() {
        $codigos = [];
        for ($i = 0; $i < self::QUANTIDADE; $i++) {
            $codigo = "";
            for ($j = 0; $j < self::TAMANHO; $j++) {
                $codigo .= self::ALFABETO[random_int(0, strlen(self::ALFABETO) - 1)];
            }
            $codigos[] = substr($codigo, 0, self::TAMANHO / 2) . "-" . substr($codigo, self::TAMANHO / 2);
        }
        return $codigos;
    }

    /**
     * Código digitado em maiúsculas, sem hífen e espaços; null se não tiver o formato de um código de recuperação.
     */
    public static function normalizar($codigo) {
        if (!is_string($codigo)) {
            return null;
        }
        $codigo = strtoupper(preg_replace("/[\\s-]+/", "", $codigo));
        if (preg_match("/^[" . self::ALFABETO . "]{" . self::TAMANHO . "}$/", $codigo) !== 1) {
            return null;
        }
        return $codigo;
    }

    /**
     * Hash guardado no banco (SHA-256 do código normalizado), ou null se o código não tiver o formato.
     */
    public static function gerarHash($codigo) {
        $normalizado = self::normalizar($codigo);
        if ($normalizado === null) {
            return null;
        }
        return Criptografia::hashToken($normalizado);
    }

    /**
     * Recorte da troca dos códigos para a auditoria: só que foram gerados, nunca os códigos.
     */
    public static function getRecorteAuditoria() {
        return ["codigosRecuperacao" => "gerados"];
    }

}
