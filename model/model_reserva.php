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

    public function getId() {
        return $this->id;
    }

    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    public function getIdPedido() {
        return $this->idPedido;
    }

    public function setIdPedido($idPedido) {
        $this->idPedido = $idPedido;
        return $this;
    }

    public function getIdVariacao() {
        return $this->idVariacao;
    }

    public function setIdVariacao($idVariacao) {
        $this->idVariacao = $idVariacao;
        return $this;
    }

    public function getQuantidade() {
        return $this->quantidade;
    }

    public function setQuantidade($quantidade) {
        $this->quantidade = $quantidade;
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

}
