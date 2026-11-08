<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\Dinheiro;

/**
 * Uma opção de entrega para o carrinho (não é tabela): um serviço cotado no Melhor Envio ou a retirada na loja.
 * O valor fica em centavos e o prazo, em dias úteis, já inclui os dias de separação da transportadora.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ModelCotacao implements JsonSerializable {

    const PREFIXO_RETIRADA = "retirada";

    private $codigo;
    private $idTransportadora;
    private $transportadora;
    private $servico;
    private $valorCentavos = 0;
    private $prazo = 0;
    private $retirada = false;
    private $descricao;

    public function getCodigo() {
        return $this->codigo;
    }

    public function setCodigo($codigo) {
        $this->codigo = $codigo;
        return $this;
    }

    public function getIdTransportadora() {
        return $this->idTransportadora;
    }

    public function setIdTransportadora($idTransportadora) {
        $this->idTransportadora = $idTransportadora;
        return $this;
    }

    public function getTransportadora() {
        return $this->transportadora;
    }

    public function setTransportadora($transportadora) {
        $this->transportadora = $transportadora;
        return $this;
    }

    public function getServico() {
        return $this->servico;
    }

    public function setServico($servico) {
        $this->servico = $servico;
        return $this;
    }

    public function getValorCentavos() {
        return $this->valorCentavos;
    }

    public function setValorCentavos($valorCentavos) {
        $this->valorCentavos = $valorCentavos;
        return $this;
    }

    public function getPrazo() {
        return $this->prazo;
    }

    public function setPrazo($prazo) {
        $this->prazo = $prazo;
        return $this;
    }

    public function isRetirada() {
        return $this->retirada;
    }

    public function setRetirada($retirada) {
        $this->retirada = $retirada;
        return $this;
    }

    public function getDescricao() {
        return $this->descricao;
    }

    public function setDescricao($descricao) {
        $this->descricao = $descricao;
        return $this;
    }

    /**
     * O código escolhido na tela é o da retirada na loja ("retirada-<id>"): o pedido não exige endereço.
     */
    public static function isCodigoRetirada($codigo) {
        return is_string($codigo) && str_starts_with($codigo, self::PREFIXO_RETIRADA . "-");
    }

    /**
     * Formato da API: {codigo, transportadora, servico, valor (reais), prazo (dias úteis), idTransportadora, retirada,
     * descricao (endereço e horário da retirada)}.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "codigo" => $this->codigo,
            "transportadora" => $this->transportadora,
            "servico" => $this->servico,
            "valor" => Dinheiro::paraDecimal($this->valorCentavos),
            "prazo" => (int) $this->prazo,
            "idTransportadora" => (int) $this->idTransportadora,
            "retirada" => $this->retirada === true,
            "descricao" => $this->descricao
        ];
    }

}
