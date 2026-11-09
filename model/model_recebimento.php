<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Meio de pagamento oferecido no checkout. Hoje só existe o PIX com confirmação manual (TIPO_PIX_MANUAL), que precisa de
 * uma conta bancária ativa. Reservados para as próximas etapas, sem implementação: 2 PIX automático (Mercado Pago), 3 cartão
 * e 4 boleto; credenciais de gateway ficam no config.php, nunca no banco.
 * resumido (não é coluna) limita o JSON ao que o cliente precisa para escolher.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ModelRecebimento implements JsonSerializable {

    const TIPO_PIX_MANUAL = 1;
    const TIPOS = [self::TIPO_PIX_MANUAL => "PIX (confirmação manual)"];
    const TAMANHO_NOME = 40;
    const TAMANHO_INSTRUCOES = 500;
    const ORDEM_MAXIMA = 99;

    private $id;
    private $tipo = self::TIPO_PIX_MANUAL;
    private $nome;
    private $instrucoes;
    private $ordem = 0;
    private $ativo = 0;
    private $idConta;

    // Não é coluna: JSON só com id, tipo e nome (GET /api/recebimentos, público).
    private $resumido = false;

    public function getId() {
        return $this->id;
    }

    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    public function getTipo() {
        return $this->tipo;
    }

    public function setTipo($tipo) {
        $this->tipo = $tipo;
        return $this;
    }

    public function getNome() {
        return $this->nome;
    }

    public function setNome($nome) {
        $this->nome = $nome;
        return $this;
    }

    public function getInstrucoes() {
        return $this->instrucoes;
    }

    public function setInstrucoes($instrucoes) {
        $this->instrucoes = $instrucoes;
        return $this;
    }

    public function getOrdem() {
        return $this->ordem;
    }

    public function setOrdem($ordem) {
        $this->ordem = $ordem;
        return $this;
    }

    public function getAtivo() {
        return $this->ativo;
    }

    public function setAtivo($ativo) {
        $this->ativo = $ativo;
        return $this;
    }

    public function getIdConta() {
        return $this->idConta;
    }

    public function setIdConta($idConta) {
        $this->idConta = $idConta;
        return $this;
    }

    public function isResumido() {
        return $this->resumido;
    }

    public function setResumido($resumido) {
        $this->resumido = $resumido;
        return $this;
    }

    public function isAtivo() {
        return (int) $this->ativo === 1;
    }

    public function isPixManual() {
        return (int) $this->tipo === self::TIPO_PIX_MANUAL;
    }

    /**
     * Tipos que já funcionam no checkout (os reservados ainda não podem ser cadastrados).
     */
    public static function isTipoValido($tipo) {
        return is_int($tipo) && isset(self::TIPOS[$tipo]);
    }

    public function getTipoDescricao() {
        if (isset(self::TIPOS[(int) $this->tipo])) {
            return self::TIPOS[(int) $this->tipo];
        }
        return null;
    }

    /**
     * Pode ser escolhido no checkout: ativo e, no PIX manual, com a conta (já carregada) ativa.
     */
    public function isDisponivel($conta) {
        if (!$this->isAtivo()) {
            return false;
        }
        if ($this->isPixManual()) {
            return $conta !== null && (int) $conta->getId() === (int) $this->idConta && $conta->isAtivo();
        }
        return true;
    }

    /**
     * Recorte para a auditoria (mapa campo => valor): nome, situação e a conta ligada.
     */
    public function getRecorteAuditoria() {
        $idConta = null;
        if ($this->idConta !== null) {
            $idConta = (int) $this->idConta;
        }
        return [
            "nome" => $this->nome,
            "ativo" => $this->isAtivo(),
            "idConta" => $idConta
        ];
    }

    /**
     * Formato da API. Painel: {id, tipo, tipoDescricao, nome, instrucoes, ordem, ativo, idConta}; resumido (checkout,
     * público): só {id, tipo, nome}, sem instruções nem conta.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        if ($this->resumido) {
            return [
                "id" => (int) $this->id,
                "tipo" => (int) $this->tipo,
                "nome" => $this->nome
            ];
        }
        $idConta = null;
        if ($this->idConta !== null) {
            $idConta = (int) $this->idConta;
        }
        return [
            "id" => (int) $this->id,
            "tipo" => (int) $this->tipo,
            "tipoDescricao" => $this->getTipoDescricao(),
            "nome" => $this->nome,
            "instrucoes" => $this->instrucoes,
            "ordem" => (int) $this->ordem,
            "ativo" => $this->isAtivo(),
            "idConta" => $idConta
        ];
    }

}
