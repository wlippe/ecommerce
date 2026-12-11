<?php

namespace Model;

/**
 * Reserva do estoque de uma variação para um pedido aguardando pagamento. Conta no disponível só enquanto expira_em não
 * passou e o pedido continua aguardando; depois deixa de contar sozinha, sem tarefa agendada.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ModelReserva {

    private $id;
    private $idPedido;
    private $idVariacao;
    private $quantidade = 1;
    private $expiraEm;
    private $criadoEm;

    /** Id da reserva. */
    public function getId() {
        return $this->id;
    }

    /** Define o id da reserva. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Id do pedido que reserva a peça. */
    public function getIdPedido() {
        return $this->idPedido;
    }

    /** Define o id do pedido que reserva a peça. */
    public function setIdPedido($idPedido) {
        $this->idPedido = $idPedido;
        return $this;
    }

    /** Id da variação reservada. */
    public function getIdVariacao() {
        return $this->idVariacao;
    }

    /** Define o id da variação reservada. */
    public function setIdVariacao($idVariacao) {
        $this->idVariacao = $idVariacao;
        return $this;
    }

    /** Quantidade reservada. */
    public function getQuantidade() {
        return $this->quantidade;
    }

    /** Define a quantidade reservada. */
    public function setQuantidade($quantidade) {
        $this->quantidade = $quantidade;
        return $this;
    }

    /** Fim da reserva (o prazo do pagamento). */
    public function getExpiraEm() {
        return $this->expiraEm;
    }

    /** Define o fim da reserva (o prazo do pagamento). */
    public function setExpiraEm($expiraEm) {
        $this->expiraEm = $expiraEm;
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

}
