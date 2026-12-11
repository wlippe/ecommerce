<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\Dinheiro;

/**
 * Comparativo do período com o anterior de mesmo tamanho (não é tabela): pedidos, faturamento, ticket médio, peças e clientes
 * novos, cada um com o valor atual, o anterior e a variação em %. O período anterior termina na véspera do início do atual.
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ModelComparativo implements JsonSerializable {

    private $de;
    private $ate;
    private $deAnterior;
    private $ateAnterior;
    private $atual;
    private $anterior;
    private $novos = 0;
    private $novosAnterior = 0;

    /** Define o período atual e o anterior de mesmo tamanho. */
    public function setPeriodo($de, $ate, $deAnterior, $ateAnterior) {
        $this->de = $de;
        $this->ate = $ate;
        $this->deAnterior = $deAnterior;
        $this->ateAnterior = $ateAnterior;
        return $this;
    }

    /** Data inicial do período. */
    public function getDe() {
        return $this->de;
    }

    /** Data final do período. */
    public function getAte() {
        return $this->ate;
    }

    /** Início do período anterior. */
    public function getDeAnterior() {
        return $this->deAnterior;
    }

    /** Fim do período anterior. */
    public function getAteAnterior() {
        return $this->ateAnterior;
    }

    /** Valores do período atual. */
    public function getAtual() {
        return $this->atual;
    }

    /** Define o período atual. */
    public function setAtual($atual) {
        $this->atual = $atual;
        return $this;
    }

    /** Valores do período anterior. */
    public function getAnterior() {
        return $this->anterior;
    }

    /** Define o período anterior. */
    public function setAnterior($anterior) {
        $this->anterior = $anterior;
        return $this;
    }

    /** Novos. */
    public function getNovos() {
        return $this->novos;
    }

    /** Define os clientes novos do período atual. */
    public function setNovos($novos) {
        $this->novos = (int) $novos;
        return $this;
    }

    /** Clientes novos do período anterior. */
    public function getNovosAnterior() {
        return $this->novosAnterior;
    }

    /** Define os clientes novos do período anterior. */
    public function setNovosAnterior($novosAnterior) {
        $this->novosAnterior = (int) $novosAnterior;
        return $this;
    }

    /**
     * Variação do atual sobre o anterior em %, com uma casa; null quando o anterior é 0 (sem divisão por zero).
     */
    public static function calcularVariacao($atual, $anterior) {
        if ($anterior == 0) {
            return null;
        }
        return round(($atual - $anterior) / $anterior * 100, 1);
    }

    /**
     * Os indicadores na ordem da tela: [{id, atual, anterior, variacao}], dinheiro em reais (a variação é calculada em centavos).
     */
    public function getIndicadores() {
        return [
            $this->montar("pedidos", $this->atual->getPedidos(), $this->anterior->getPedidos(), false),
            $this->montar("faturamento", $this->atual->getFaturamento(), $this->anterior->getFaturamento(), true),
            $this->montar("ticketMedio", $this->atual->getTicketMedio(), $this->anterior->getTicketMedio(), true),
            $this->montar("pecas", $this->atual->getPecas(), $this->anterior->getPecas(), false),
            $this->montar("novos", $this->novos, $this->novosAnterior, false)
        ];
    }

    /** Monta um indicador {id, atual, anterior, variacao}; dinheiro sai em reais. */
    private function montar($id, $atual, $anterior, $dinheiro) {
        $variacao = self::calcularVariacao($atual, $anterior);
        if ($dinheiro) {
            $atual = Dinheiro::paraDecimal($atual);
            $anterior = Dinheiro::paraDecimal($anterior);
        }
        return ["id" => $id, "atual" => $atual, "anterior" => $anterior, "variacao" => $variacao];
    }

    /**
     * Formato da API: {de, ate, deAnterior, ateAnterior, indicadores: [{id, atual, anterior, variacao}]}.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "de" => $this->de,
            "ate" => $this->ate,
            "deAnterior" => $this->deAnterior,
            "ateAnterior" => $this->ateAnterior,
            "indicadores" => $this->getIndicadores()
        ];
    }

}
