<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Conta bancária da loja que recebe o PIX manual: titular, CPF/CNPJ (só dígitos), banco, agência, número e a chave PIX.
 * A chave é guardada já normalizada para o tipo (CPF/CNPJ só dígitos, e-mail em minúsculas, telefone "+55DDNNNNNNNNN",
 * aleatória como UUID em minúsculas), que é o formato colado no app do banco.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ModelConta implements JsonSerializable {

    const CHAVE_CPF = 1;
    const CHAVE_CNPJ = 2;
    const CHAVE_EMAIL = 3;
    const CHAVE_TELEFONE = 4;
    const CHAVE_ALEATORIA = 5;
    const TIPOS_CHAVE = [
        self::CHAVE_CPF => "CPF",
        self::CHAVE_CNPJ => "CNPJ",
        self::CHAVE_EMAIL => "E-mail",
        self::CHAVE_TELEFONE => "Telefone",
        self::CHAVE_ALEATORIA => "Chave aleatória"
    ];
    const TAMANHO_TITULAR = 100;
    const TAMANHO_BANCO = 60;
    const TAMANHO_AGENCIA = 10;
    const TAMANHO_NUMERO = 20;
    // Limite do e-mail como chave PIX no padrão do Banco Central.
    const TAMANHO_CHAVE = 77;

    private $id;
    private $titular;
    private $documento;
    private $banco;
    private $agencia;
    private $numero;
    private $tipoChave = self::CHAVE_CPF;
    private $chave;
    private $ativo = 1;

    /** Id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Titular. */
    public function getTitular() {
        return $this->titular;
    }

    /** Define o titular. */
    public function setTitular($titular) {
        $this->titular = $titular;
        return $this;
    }

    /** Documento (CPF ou CNPJ, só dígitos). */
    public function getDocumento() {
        return $this->documento;
    }

    /** Define o documento (CPF ou CNPJ). */
    public function setDocumento($documento) {
        $this->documento = $documento;
        return $this;
    }

    /** Banco. */
    public function getBanco() {
        return $this->banco;
    }

    /** Define o banco. */
    public function setBanco($banco) {
        $this->banco = $banco;
        return $this;
    }

    /** Agência. */
    public function getAgencia() {
        return $this->agencia;
    }

    /** Define a agência. */
    public function setAgencia($agencia) {
        $this->agencia = $agencia;
        return $this;
    }

    /** Número da conta. */
    public function getNumero() {
        return $this->numero;
    }

    /** Define o número da conta. */
    public function setNumero($numero) {
        $this->numero = $numero;
        return $this;
    }

    /** Tipo da chave PIX (CHAVE_*). */
    public function getTipoChave() {
        return $this->tipoChave;
    }

    /** Define o tipo da chave PIX. */
    public function setTipoChave($tipoChave) {
        $this->tipoChave = $tipoChave;
        return $this;
    }

    /** Chave PIX normalizada. */
    public function getChave() {
        return $this->chave;
    }

    /** Define a chave PIX. */
    public function setChave($chave) {
        $this->chave = $chave;
        return $this;
    }

    /** Indica se está ativo. */
    public function getAtivo() {
        return $this->ativo;
    }

    /** Define se está ativo. */
    public function setAtivo($ativo) {
        $this->ativo = $ativo;
        return $this;
    }

    /** Conta que pode receber o PIX. */
    public function isAtivo() {
        return (int) $this->ativo === 1;
    }

    /** Confere se o tipo da chave PIX é conhecido. */
    public static function isTipoChaveValido($tipo) {
        return is_int($tipo) && isset(self::TIPOS_CHAVE[$tipo]);
    }

    /** Texto do tipo da chave; null se desconhecido. */
    public static function getTipoChaveDescricao($tipo) {
        if (isset(self::TIPOS_CHAVE[(int) $tipo])) {
            return self::TIPOS_CHAVE[(int) $tipo];
        }
        return null;
    }

    /**
     * Agência ou número da conta: dígitos, com hífen e dígito verificador (que pode ser X) opcionais.
     */
    public static function isCodigoBancarioValido($codigo, $tamanho) {
        return is_string($codigo) && mb_strlen($codigo) <= $tamanho && preg_match("/^[0-9]+(-[0-9xX])?$/", $codigo) === 1;
    }

    /**
     * Converte a chave digitada para o formato guardado, conforme o tipo; null se não couber no formato (os dígitos
     * verificadores de CPF e CNPJ e o e-mail são conferidos pelo Validate).
     */
    public static function normalizarChave($tipo, $texto) {
        if (!is_string($texto) || trim($texto) === "") {
            return null;
        }
        $texto = trim($texto);
        $digitos = preg_replace("/\D/", "", $texto);
        if ($tipo === self::CHAVE_CPF && strlen($digitos) === 11) {
            return $digitos;
        }
        if ($tipo === self::CHAVE_CNPJ && strlen($digitos) === 14) {
            return $digitos;
        }
        if ($tipo === self::CHAVE_EMAIL && mb_strlen($texto) <= self::TAMANHO_CHAVE) {
            return strtolower($texto);
        }
        // Telefone com DDI 55, DDD e número (10 ou 11 dígitos depois do 55); sem o 55, ele é acrescentado.
        if ($tipo === self::CHAVE_TELEFONE) {
            if (preg_match("/^[0-9]{10,11}$/", $digitos) === 1) {
                $digitos = "55" . $digitos;
            }
            if (preg_match("/^55[1-9][0-9][0-9]{8,9}$/", $digitos) === 1) {
                return "+" . $digitos;
            }
            return null;
        }
        $aleatoria = strtolower($texto);
        if ($tipo === self::CHAVE_ALEATORIA && preg_match("/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/", $aleatoria) === 1) {
            return $aleatoria;
        }
        return null;
    }

    /**
     * Recorte para a auditoria (mapa campo => valor): titular, banco, tipo da chave e situação, com o documento e a chave PIX
     * mascarados (só o final). Agência e número da conta ficam de fora.
     */
    public function getRecorteAuditoria() {
        return [
            "titular" => $this->titular,
            "documento" => ModelAuditoria::mascarar($this->documento),
            "banco" => $this->banco,
            "tipoChave" => self::getTipoChaveDescricao($this->tipoChave),
            "chave" => ModelAuditoria::mascarar($this->chave),
            "ativo" => $this->isAtivo()
        ];
    }

    /**
     * Formato da API (painel): {id, titular, documento, banco, agencia, numero, tipoChave, tipoChaveDescricao, chave, ativo}.
     * Os dados bancários só saem no painel; o cliente vê a fotografia gravada no pedido.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "id" => (int) $this->id,
            "titular" => $this->titular,
            "documento" => $this->documento,
            "banco" => $this->banco,
            "agencia" => $this->agencia,
            "numero" => $this->numero,
            "tipoChave" => (int) $this->tipoChave,
            "tipoChaveDescricao" => self::getTipoChaveDescricao($this->tipoChave),
            "chave" => $this->chave,
            "ativo" => $this->isAtivo()
        ];
    }

}
