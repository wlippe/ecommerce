<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Relatório de clientes do período (não é tabela): novos (cadastro), compradores, recorrentes, inativos e os maiores compradores
 * (ModelComprador). Comprador = quem teve pedido pago no período; recorrente = comprador que já tinha pedido pago antes do
 * período; inativo = já comprou até o fim do período, mas não nos últimos N dias dele.
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ModelPublico implements JsonSerializable {

    const DIAS_PADRAO = 90;
    const DIAS_MINIMO = 30;
    const DIAS_MAXIMO = 365;

    private $de;
    private $ate;
    private $dias = self::DIAS_PADRAO;
    private $novos = 0;
    private $compradores = 0;
    private $recorrentes = 0;
    private $inativos = 0;
    private $top = [];

    /** Primeiro dia do período (AAAA-MM-DD). */
    public function getDe() {
        return $this->de;
    }

    /** Define o primeiro dia do período (AAAA-MM-DD). */
    public function setDe($de) {
        $this->de = $de;
        return $this;
    }

    /** Último dia do período (AAAA-MM-DD, inclusivo). */
    public function getAte() {
        return $this->ate;
    }

    /** Define o último dia do período (AAAA-MM-DD, inclusivo). */
    public function setAte($ate) {
        $this->ate = $ate;
        return $this;
    }

    /** Janela, em dias, que define o cliente inativo. */
    public function getDias() {
        return $this->dias;
    }

    /** Define a janela, em dias, que define o cliente inativo. */
    public function setDias($dias) {
        $this->dias = (int) $dias;
        return $this;
    }

    /** Quantidade de clientes cadastrados no período. */
    public function getNovos() {
        return $this->novos;
    }

    /** Define a quantidade de clientes cadastrados no período. */
    public function setNovos($novos) {
        $this->novos = (int) $novos;
        return $this;
    }

    /** Quantidade de clientes com pedido pago no período. */
    public function getCompradores() {
        return $this->compradores;
    }

    /** Define a quantidade de clientes com pedido pago no período. */
    public function setCompradores($compradores) {
        $this->compradores = (int) $compradores;
        return $this;
    }

    /** Quantidade de compradores que já tinham pedido pago antes do período. */
    public function getRecorrentes() {
        return $this->recorrentes;
    }

    /** Define a quantidade de compradores que já tinham pedido pago antes do período. */
    public function setRecorrentes($recorrentes) {
        $this->recorrentes = (int) $recorrentes;
        return $this;
    }

    /** Quantidade de clientes que já compraram e não compram há dias dias. */
    public function getInativos() {
        return $this->inativos;
    }

    /** Define a quantidade de clientes que já compraram e não compram há dias dias. */
    public function setInativos($inativos) {
        $this->inativos = (int) $inativos;
        return $this;
    }

    /** Maiores compradores do período (ModelComprador[], do que mais pagou ao que menos). */
    public function getTop() {
        return $this->top;
    }

    /** Define os maiores compradores do período (ModelComprador[], do que mais pagou ao que menos). */
    public function setTop($top) {
        $this->top = $top;
        return $this;
    }

    /**
     * Formato da API: {de, ate, dias, novos, compradores, recorrentes, inativos, top: ModelComprador[]}.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "de" => $this->de,
            "ate" => $this->ate,
            "dias" => $this->dias,
            "novos" => $this->novos,
            "compradores" => $this->compradores,
            "recorrentes" => $this->recorrentes,
            "inativos" => $this->inativos,
            "top" => $this->top
        ];
    }

}
