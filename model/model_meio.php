<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\Dinheiro;

/**
 * Recebido por meio de pagamento no período (não é tabela): tipo e nome da fotografia do pedido, pedidos e valor em centavos.
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ModelMeio implements JsonSerializable {

    private $tipo;
    private $nome;
    private $pedidos = 0;
    private $valor = 0;

    /** Retorna o tipo. */
    public function getTipo() {
        return $this->tipo;
    }

    /** Define o tipo. */
    public function setTipo($tipo) {
        $this->tipo = (int) $tipo;
        return $this;
    }

    /** Retorna o nome. */
    public function getNome() {
        return $this->nome;
    }

    /** Define o nome. */
    public function setNome($nome) {
        $this->nome = $nome;
        return $this;
    }

    /** Retorna a quantidade de pedidos. */
    public function getPedidos() {
        return $this->pedidos;
    }

    /** Define a quantidade de pedidos. */
    public function setPedidos($pedidos) {
        $this->pedidos = (int) $pedidos;
        return $this;
    }

    /** Retorna o valor. */
    public function getValor() {
        return $this->valor;
    }

    /** Define o valor. */
    public function setValor($valor) {
        $this->valor = (int) $valor;
        return $this;
    }

    /**
     * Formato da API: {tipo, nome, pedidos, valor (reais)}.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "tipo" => $this->tipo,
            "nome" => $this->nome,
            "pedidos" => $this->pedidos,
            "valor" => Dinheiro::paraDecimal($this->valor)
        ];
    }

}
