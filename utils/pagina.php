<?php

namespace Utils;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Pedido de uma página de lista (pagina, por_pagina, busca, ordem e direção) e, depois da consulta, o total de registros.
 * Vai como meta da resposta ({pagina, porPagina, total}) pelo HttpResponse::sucesso.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class Pagina implements JsonSerializable {

    const POR_PAGINA_PADRAO = 20;
    const POR_PAGINA_MAXIMO = 100;
    const PAGINA_MAXIMA = 1000000;
    const TAMANHO_BUSCA = 100;

    private $pagina = 1;
    private $porPagina = self::POR_PAGINA_PADRAO;
    private $total = 0;
    private $busca = null;
    private $ordem = null;
    private $crescente = true;

    public function getPagina() {
        return $this->pagina;
    }

    /**
     * Número da página (1 em diante); inválido ou menor que 1 vira 1.
     */
    public function setPagina($pagina) {
        if (!is_int($pagina) || $pagina < 1) {
            $pagina = 1;
        }
        $this->pagina = min($pagina, self::PAGINA_MAXIMA);
        return $this;
    }

    public function getPorPagina() {
        return $this->porPagina;
    }

    /**
     * Itens por página: inválido ou menor que 1 vira o padrão; acima do máximo fica no máximo.
     */
    public function setPorPagina($porPagina) {
        if (!is_int($porPagina) || $porPagina < 1) {
            $porPagina = self::POR_PAGINA_PADRAO;
        }
        $this->porPagina = min($porPagina, self::POR_PAGINA_MAXIMO);
        return $this;
    }

    public function getTotal() {
        return $this->total;
    }

    public function setTotal($total) {
        $this->total = (int) $total;
        return $this;
    }

    public function getBusca() {
        return $this->busca;
    }

    public function setBusca($busca) {
        if ($busca !== null) {
            $busca = mb_substr($busca, 0, self::TAMANHO_BUSCA);
        }
        $this->busca = $busca;
        return $this;
    }

    public function getOrdem() {
        return $this->ordem;
    }

    public function setOrdem($ordem) {
        $this->ordem = $ordem;
        return $this;
    }

    public function isCrescente() {
        return $this->crescente;
    }

    public function setCrescente($crescente) {
        $this->crescente = (bool) $crescente;
        return $this;
    }

    /**
     * Quantos registros pular (OFFSET) para chegar à página.
     */
    public function getOffset() {
        return ($this->pagina - 1) * $this->porPagina;
    }

    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "pagina" => $this->pagina,
            "porPagina" => $this->porPagina,
            "total" => $this->total
        ];
    }

}
