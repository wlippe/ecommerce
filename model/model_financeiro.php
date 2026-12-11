<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\Dinheiro;

/**
 * Relatório financeiro do período (não é tabela), em centavos: o recebido (total dos pedidos pagos, pela data do pagamento) por
 * meio de pagamento (ModelMeio), os descontos de promoção, do cupom (E52) e do meio de pagamento, o frete cobrado, os estornos e a margem
 * bruta dos itens. A margem só considera os itens com custo na fotografia (receitaComCusto menos custo), antes do desconto do
 * meio de pagamento e do frete; a cobertura é a parte das peças vendidas que tinha custo.
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ModelFinanceiro implements JsonSerializable {

    private $de;
    private $ate;
    private $pedidos = 0;
    private $recebido = 0;
    private $meios = [];
    private $descontoPromocao = 0;
    private $descontoMeio = 0;
    private $descontoCupom = 0;
    private $descontoAutomatico = 0;
    private $frete = 0;
    private $estornosPendentes = 0;
    private $valorEstornosPendentes = 0;
    private $estornados = 0;
    private $valorEstornados = 0;
    private $pecas = 0;
    private $pecasComCusto = 0;
    private $receitaItens = 0;
    private $receitaComCusto = 0;
    private $custo = 0;

    /** Retorna a data inicial do período (AAAA-MM-DD). */
    public function getDe() {
        return $this->de;
    }

    /** Define a data inicial do período (AAAA-MM-DD). */
    public function setDe($de) {
        $this->de = $de;
        return $this;
    }

    /** Retorna a data final do período (AAAA-MM-DD). */
    public function getAte() {
        return $this->ate;
    }

    /** Define a data final do período (AAAA-MM-DD). */
    public function setAte($ate) {
        $this->ate = $ate;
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

    /** Retorna o total recebido em reais. */
    public function getRecebido() {
        return $this->recebido;
    }

    /** Define o total recebido em reais. */
    public function setRecebido($recebido) {
        $this->recebido = (int) $recebido;
        return $this;
    }

    /** Retorna os totais recebidos por meio de pagamento. */
    public function getMeios() {
        return $this->meios;
    }

    /** Define os totais recebidos por meio de pagamento. */
    public function setMeios($meios) {
        $this->meios = $meios;
        return $this;
    }

    /** Retorna o desconto de promoção. */
    public function getDescontoPromocao() {
        return $this->descontoPromocao;
    }

    /** Define o desconto de promoção. */
    public function setDescontoPromocao($descontoPromocao) {
        $this->descontoPromocao = (int) $descontoPromocao;
        return $this;
    }

    /** Retorna o total de desconto do meio de pagamento. */
    public function getDescontoMeio() {
        return $this->descontoMeio;
    }

    /** Define o total de desconto do meio de pagamento. */
    public function setDescontoMeio($descontoMeio) {
        $this->descontoMeio = (int) $descontoMeio;
        return $this;
    }

    /** Retorna o total de desconto de cupom. */
    public function getDescontoCupom() {
        return $this->descontoCupom;
    }

    /** Define o total de desconto de cupom. */
    public function setDescontoCupom($descontoCupom) {
        $this->descontoCupom = (int) $descontoCupom;
        return $this;
    }

    /** Retorna o total de descontos automáticos. */
    public function getDescontoAutomatico() {
        return $this->descontoAutomatico;
    }

    /** Define o total de descontos automáticos. */
    public function setDescontoAutomatico($descontoAutomatico) {
        $this->descontoAutomatico = (int) $descontoAutomatico;
        return $this;
    }

    /** Retorna o total de frete. */
    public function getFrete() {
        return $this->frete;
    }

    /** Define o total de frete. */
    public function setFrete($frete) {
        $this->frete = (int) $frete;
        return $this;
    }

    /** Retorna a quantidade de estornos pendentes. */
    public function getEstornosPendentes() {
        return $this->estornosPendentes;
    }

    /** Define a quantidade de estornos pendentes. */
    public function setEstornosPendentes($estornosPendentes) {
        $this->estornosPendentes = (int) $estornosPendentes;
        return $this;
    }

    /** Retorna o valor dos estornos pendentes. */
    public function getValorEstornosPendentes() {
        return $this->valorEstornosPendentes;
    }

    /** Define o valor dos estornos pendentes. */
    public function setValorEstornosPendentes($valorEstornosPendentes) {
        $this->valorEstornosPendentes = (int) $valorEstornosPendentes;
        return $this;
    }

    /** Retorna a quantidade de pedidos estornados. */
    public function getEstornados() {
        return $this->estornados;
    }

    /** Define a quantidade de pedidos estornados. */
    public function setEstornados($estornados) {
        $this->estornados = (int) $estornados;
        return $this;
    }

    /** Retorna o valor dos pedidos estornados. */
    public function getValorEstornados() {
        return $this->valorEstornados;
    }

    /** Define o valor dos pedidos estornados. */
    public function setValorEstornados($valorEstornados) {
        $this->valorEstornados = (int) $valorEstornados;
        return $this;
    }

    /** Retorna a quantidade de peças vendidas. */
    public function getPecas() {
        return $this->pecas;
    }

    /** Define a quantidade de peças vendidas. */
    public function setPecas($pecas) {
        $this->pecas = (int) $pecas;
        return $this;
    }

    /** Retorna a quantidade de peças vendidas com custo. */
    public function getPecasComCusto() {
        return $this->pecasComCusto;
    }

    /** Define a quantidade de peças vendidas com custo. */
    public function setPecasComCusto($pecasComCusto) {
        $this->pecasComCusto = (int) $pecasComCusto;
        return $this;
    }

    /** Retorna a receita total dos itens. */
    public function getReceitaItens() {
        return $this->receitaItens;
    }

    /** Define a receita total dos itens. */
    public function setReceitaItens($receitaItens) {
        $this->receitaItens = (int) $receitaItens;
        return $this;
    }

    /** Retorna a receita dos itens que têm custo. */
    public function getReceitaComCusto() {
        return $this->receitaComCusto;
    }

    /** Define a receita dos itens que têm custo. */
    public function setReceitaComCusto($receitaComCusto) {
        $this->receitaComCusto = (int) $receitaComCusto;
        return $this;
    }

    /** Retorna o custo (fotografia na compra). */
    public function getCusto() {
        return $this->custo;
    }

    /** Define o custo (fotografia na compra). */
    public function setCusto($custo) {
        $this->custo = (int) $custo;
        return $this;
    }

    /**
     * Margem bruta em centavos dos itens com custo (receita deles menos o custo); null se nenhuma peça vendida tinha custo.
     */
    public function getMargem() {
        if ($this->pecasComCusto < 1) {
            return null;
        }
        return $this->receitaComCusto - $this->custo;
    }

    /**
     * Margem sobre a receita dos itens com custo, em percentual com uma casa; null sem margem ou sem receita.
     */
    public function getMargemPercentual() {
        $margem = $this->getMargem();
        if ($margem === null || $this->receitaComCusto < 1) {
            return null;
        }
        return round($margem * 100 / $this->receitaComCusto, 1);
    }

    /**
     * Parte das peças vendidas que tinha custo, em percentual com uma casa; 0 sem peças.
     */
    public function getCobertura() {
        if ($this->pecas < 1) {
            return 0;
        }
        return round($this->pecasComCusto * 100 / $this->pecas, 1);
    }

    /**
     * Formato da API (período, totais, meios, descontos, estornos, peças, custo e margem); valores em reais, percentuais de 0 a 100.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $margem = $this->getMargem();
        if ($margem !== null) {
            $margem = Dinheiro::paraDecimal($margem);
        }
        return [
            "de" => $this->de,
            "ate" => $this->ate,
            "pedidos" => $this->pedidos,
            "recebido" => Dinheiro::paraDecimal($this->recebido),
            "meios" => $this->meios,
            "descontoPromocao" => Dinheiro::paraDecimal($this->descontoPromocao),
            "descontoMeio" => Dinheiro::paraDecimal($this->descontoMeio),
            "descontoCupom" => Dinheiro::paraDecimal($this->descontoCupom),
            "descontoAutomatico" => Dinheiro::paraDecimal($this->descontoAutomatico),
            "frete" => Dinheiro::paraDecimal($this->frete),
            "estornosPendentes" => $this->estornosPendentes,
            "valorEstornosPendentes" => Dinheiro::paraDecimal($this->valorEstornosPendentes),
            "estornados" => $this->estornados,
            "valorEstornados" => Dinheiro::paraDecimal($this->valorEstornados),
            "pecas" => $this->pecas,
            "pecasComCusto" => $this->pecasComCusto,
            "receitaItens" => Dinheiro::paraDecimal($this->receitaItens),
            "receitaComCusto" => Dinheiro::paraDecimal($this->receitaComCusto),
            "custo" => Dinheiro::paraDecimal($this->custo),
            "margem" => $margem,
            "margemPercentual" => $this->getMargemPercentual(),
            "cobertura" => $this->getCobertura()
        ];
    }

}
