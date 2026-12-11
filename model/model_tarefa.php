<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Resumo de uma execução das tarefas agendadas (E56; não é tabela): quantos pedidos expiraram, quantos e-mails de carrinho
 * abandonado e de campanhas foram registrados e enviados e quantas falhas houve. Só contagens, nunca dado pessoal.
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class ModelTarefa implements JsonSerializable {

    private $expirados = 0;
    private $carrinhosRegistrados = 0;
    private $carrinhosEnviados = 0;
    private $campanhasRegistradas = 0;
    private $campanhasEnviadas = 0;
    private $reenviados = 0;
    private $falhas = 0;

    /** Quantidade de e-mails de pedido reenviados com sucesso. */
    public function getReenviados() {
        return $this->reenviados;
    }

    /** Conta mais um e-mail de pedido reenviado. */
    public function somarReenviado() {
        $this->reenviados++;
        return $this;
    }

    /** Quantidade de pedidos expirados na execução. */
    public function getExpirados() {
        return $this->expirados;
    }

    /** Define a quantidade de pedidos expirados na execução. */
    public function setExpirados($expirados) {
        $this->expirados = (int) $expirados;
        return $this;
    }

    /** Quantidade de e-mails de carrinho abandonado registrados. */
    public function getCarrinhosRegistrados() {
        return $this->carrinhosRegistrados;
    }

    /** Conta mais um e-mail de carrinho abandonado registrado. */
    public function somarCarrinhoRegistrado() {
        $this->carrinhosRegistrados++;
        return $this;
    }

    /** Quantidade de e-mails de carrinho abandonado enviados. */
    public function getCarrinhosEnviados() {
        return $this->carrinhosEnviados;
    }

    /** Conta mais um e-mail de carrinho abandonado enviado. */
    public function somarCarrinhoEnviado() {
        $this->carrinhosEnviados++;
        return $this;
    }

    /** Quantidade de e-mails de campanha registrados. */
    public function getCampanhasRegistradas() {
        return $this->campanhasRegistradas;
    }

    /** Conta mais um e-mail de campanha registrado. */
    public function somarCampanhaRegistrada() {
        $this->campanhasRegistradas++;
        return $this;
    }

    /** Quantidade de e-mails de campanha enviados. */
    public function getCampanhasEnviadas() {
        return $this->campanhasEnviadas;
    }

    /** Conta mais um e-mail de campanha enviado. */
    public function somarCampanhaEnviada() {
        $this->campanhasEnviadas++;
        return $this;
    }

    /** Quantidade de falhas da execução. */
    public function getFalhas() {
        return $this->falhas;
    }

    /** Conta mais uma falha da execução. */
    public function somarFalha() {
        $this->falhas++;
        return $this;
    }

    /** Formato da API: as contagens da execução (nunca dado pessoal). */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "expirados" => $this->expirados,
            "carrinhosRegistrados" => $this->carrinhosRegistrados,
            "carrinhosEnviados" => $this->carrinhosEnviados,
            "campanhasRegistradas" => $this->campanhasRegistradas,
            "campanhasEnviadas" => $this->campanhasEnviadas,
            "reenviados" => $this->reenviados,
            "falhas" => $this->falhas
        ];
    }

}
