<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Transportadora da loja: Melhor Envio (cotação pela API a partir do CEP de origem), manual (reservado para o cadastro futuro
 * com tabela própria; ainda não cota) ou a retirada na loja (linha única, grátis, com endereço e horário em descricao).
 * prazoExtra são os dias de separação somados ao prazo; servicos são os ids aceitos do Melhor Envio ("1,2"; null = todos).
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ModelTransportadora implements JsonSerializable {

    const TIPO_MELHOR_ENVIO = 1;
    const TIPO_MANUAL = 2;
    const TIPO_RETIRADA = 3;
    const TAMANHO_NOME = 60;
    const TAMANHO_DESCRICAO = 300;
    const TAMANHO_SERVICOS = 100;
    const PRAZO_EXTRA_MAXIMO = 30;

    private $id;
    private $nome;
    private $tipo = self::TIPO_MELHOR_ENVIO;
    private $ativo = 0;
    private $prazoExtra = 0;
    private $cep;
    private $servicos;
    private $descricao;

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

    public function getTipo() {
        return $this->tipo;
    }

    public function setTipo($tipo) {
        $this->tipo = $tipo;
        return $this;
    }

    public function getAtivo() {
        return $this->ativo;
    }

    public function setAtivo($ativo) {
        $this->ativo = $ativo;
        return $this;
    }

    public function getPrazoExtra() {
        return $this->prazoExtra;
    }

    public function setPrazoExtra($prazoExtra) {
        $this->prazoExtra = $prazoExtra;
        return $this;
    }

    public function getCep() {
        return $this->cep;
    }

    public function setCep($cep) {
        $this->cep = $cep;
        return $this;
    }

    public function getServicos() {
        return $this->servicos;
    }

    public function setServicos($servicos) {
        $this->servicos = $servicos;
        return $this;
    }

    public function getDescricao() {
        return $this->descricao;
    }

    public function setDescricao($descricao) {
        $this->descricao = $descricao;
        return $this;
    }

    public function isAtivo() {
        return (int) $this->ativo === 1;
    }

    public function isMelhorEnvio() {
        return (int) $this->tipo === self::TIPO_MELHOR_ENVIO;
    }

    public function isRetirada() {
        return (int) $this->tipo === self::TIPO_RETIRADA;
    }

    /**
     * Tipos que o painel pode cadastrar (a retirada já vem do dados_iniciais.sql e é única).
     */
    public static function isTipoCadastravel($tipo) {
        return $tipo === self::TIPO_MELHOR_ENVIO || $tipo === self::TIPO_MANUAL;
    }

    /**
     * CEP só com os 8 dígitos (sem hífen).
     */
    public static function isCepValido($cep) {
        return is_string($cep) && preg_match("/^\d{8}$/", $cep) === 1;
    }

    /**
     * Converte o texto digitado ("1, 2 ,17") na lista do banco ("1,2,17"), sem repetir; "" se vazio, null se inválido.
     */
    public static function normalizarServicos($texto) {
        if ($texto === null || trim($texto) === "") {
            return "";
        }
        $ids = [];
        foreach (explode(",", $texto) as $parte) {
            $parte = trim($parte);
            if (preg_match("/^\d{1,4}$/", $parte) !== 1 || (int) $parte < 1) {
                return null;
            }
            $ids[(int) $parte] = (int) $parte;
        }
        return implode(",", $ids);
    }

    /**
     * Ids dos serviços aceitos; lista vazia quando aceita todos.
     */
    public function getListaServicos() {
        $ids = [];
        if ($this->servicos === null || $this->servicos === "") {
            return $ids;
        }
        foreach (explode(",", $this->servicos) as $parte) {
            $ids[] = (int) $parte;
        }
        return $ids;
    }

    public function isServicoAceito($idServico) {
        $ids = $this->getListaServicos();
        return count($ids) === 0 || in_array((int) $idServico, $ids, true);
    }

    /**
     * Recorte para a auditoria (mapa campo => valor): nome, situação e CEP de origem.
     */
    public function getRecorteAuditoria() {
        return [
            "nome" => $this->nome,
            "ativo" => $this->isAtivo(),
            "cep" => $this->cep
        ];
    }

    /**
     * Formato da API (painel): {id, nome, tipo (1/2/3), ativo, prazoExtra, cep, servicos, descricao}.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "id" => (int) $this->id,
            "nome" => $this->nome,
            "tipo" => (int) $this->tipo,
            "ativo" => $this->isAtivo(),
            "prazoExtra" => (int) $this->prazoExtra,
            "cep" => $this->cep,
            "servicos" => $this->servicos,
            "descricao" => $this->descricao
        ];
    }

}
