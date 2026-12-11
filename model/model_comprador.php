<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\Dinheiro;

/**
 * Uma linha do ranking de clientes (não é tabela): nome e e-mail da conta, pedidos pagos e valor pago no período, em centavos.
 * Nunca leva CPF nem endereço.
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ModelComprador implements JsonSerializable {

    private $nome;
    private $email;
    private $pedidos = 0;
    private $valor = 0;

    /** Nome. */
    public function getNome() {
        return $this->nome;
    }

    /** Define o nome. */
    public function setNome($nome) {
        $this->nome = $nome;
        return $this;
    }

    /** E-mail. */
    public function getEmail() {
        return $this->email;
    }

    /** Define o e-mail. */
    public function setEmail($email) {
        $this->email = $email;
        return $this;
    }

    /** Pedidos. */
    public function getPedidos() {
        return $this->pedidos;
    }

    /** Define a quantidade de pedidos pagos. */
    public function setPedidos($pedidos) {
        $this->pedidos = (int) $pedidos;
        return $this;
    }

    /** Valor pago em centavos. */
    public function getValor() {
        return $this->valor;
    }

    /** Define o valor pago em centavos. */
    public function setValor($valor) {
        $this->valor = (int) $valor;
        return $this;
    }

    /**
     * Formato da API: {nome, email, pedidos, valor (reais)}.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return ["nome" => $this->nome, "email" => $this->email, "pedidos" => $this->pedidos, "valor" => Dinheiro::paraDecimal($this->valor)];
    }

}
