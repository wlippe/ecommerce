<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\Dinheiro;

/**
 * Resultado das promoções automáticas (E53) sobre as linhas do carrinho, sem tabela: é o único lugar que decide qual promoção
 * vale em cada linha. Cada linha recebe a promoção que mais a desconta (as promoções não acumulam entre si; empate fica com a
 * de menor ordem). O frete grátis é independente: vale se o subtotal já com os descontos de produto, antes do frete e do
 * cupom, atinge o mínimo. As linhas precisam ter getIdCategoria, getPrecoNormalCentavos, getPrecoCentavos, getQuantidade,
 * getSubtotalCentavos, setPromocaoCentavos e setPromocao (ModelCarrinho).
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ModelDesconto implements JsonSerializable {

    const TAMANHO_NOMES = 150;
    const SEPARADOR = " · ";

    private $promocoes = [];
    private $totalCentavos = 0;
    private $linhasCentavos = [];
    private $freteGratis = false;

    /** Promoções. */
    public function getPromocoes() {
        return $this->promocoes;
    }

    /** Total do desconto em centavos. */
    public function getTotalCentavos() {
        return $this->totalCentavos;
    }

    /** Indica se o frete foi dispensado pelo cupom. */
    public function isFreteGratis() {
        return $this->freteGratis;
    }

    /**
     * Desconto da linha de posição $indice (a ordem das linhas passadas ao calcular), em centavos.
     */
    public function getDescontoLinha($indice) {
        if (!isset($this->linhasCentavos[$indice])) {
            return 0;
        }
        return $this->linhasCentavos[$indice];
    }

    /**
     * Calcula as promoções sobre as linhas (lista, só as que entram na compra), grava em cada linha o desconto e o nome da
     * promoção aplicada e devolve o resultado. Sem promoção, tudo zerado.
     */
    public static function calcular($promocoes, $linhas) {
        $resultado = new ModelDesconto();
        $linhas = array_values($linhas);
        $melhores = [];
        $donos = [];
        foreach ($linhas as $linha) {
            $melhores[] = 0;
            $donos[] = -1;
        }
        $fretes = [];
        foreach ($promocoes as $posicao => $promocao) {
            $promocao->setDescontoCentavos(0);
            if ($promocao->isFreteGratis()) {
                $fretes[] = $promocao;
                continue;
            }
            $descontos = $promocao->calcularLinhas($linhas);
            foreach ($descontos as $indice => $desconto) {
                if ($desconto > $melhores[$indice]) {
                    $melhores[$indice] = $desconto;
                    $donos[$indice] = $posicao;
                }
            }
        }

        $resultado->linhasCentavos = $melhores;
        $subtotal = 0;
        $aplicadas = [];
        foreach ($linhas as $indice => $linha) {
            $linha->setPromocaoCentavos($melhores[$indice]);
            $linha->setPromocao(null);
            $subtotal += $linha->getSubtotalCentavos() - $melhores[$indice];
            if ($donos[$indice] >= 0) {
                $promocao = $promocoes[$donos[$indice]];
                $promocao->setDescontoCentavos($promocao->getDescontoCentavos() + $melhores[$indice]);
                $linha->setPromocao($promocao->getNome());
                $resultado->totalCentavos += $melhores[$indice];
                $aplicadas[$donos[$indice]] = $promocao;
            }
        }
        foreach ($fretes as $promocao) {
            if ($subtotal >= $promocao->getMinimoCentavos() && !$resultado->freteGratis) {
                $resultado->freteGratis = true;
                $aplicadas[$promocao->getId() + 1000000] = $promocao;
            }
        }
        ksort($aplicadas);
        $resultado->promocoes = array_values($aplicadas);
        return $resultado;
    }

    /**
     * Nomes das promoções aplicadas, separados por " · " e cortados no tamanho da coluna do pedido; null se nenhuma. Os
     * descontos nos produtos entram com $comProdutos e a promoção de frete grátis com $comFrete.
     */
    public function getNomes($comProdutos, $comFrete) {
        $nomes = [];
        foreach ($this->promocoes as $promocao) {
            $entra = $comProdutos;
            if ($promocao->isFreteGratis()) {
                $entra = $comFrete;
            }
            if ($entra && !in_array($promocao->getNome(), $nomes, true)) {
                $nomes[] = $promocao->getNome();
            }
        }
        if (count($nomes) === 0) {
            return null;
        }
        return mb_substr(implode(self::SEPARADOR, $nomes), 0, self::TAMANHO_NOMES);
    }

    /**
     * Formato da API (meta do carrinho): {promocoes: [{nome, tipo, desconto, freteGratis}], desconto, freteGratis}; valores em reais.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $lista = [];
        foreach ($this->promocoes as $promocao) {
            $lista[] = [
                "nome" => $promocao->getNome(),
                "tipo" => (int) $promocao->getTipo(),
                "desconto" => Dinheiro::paraDecimal($promocao->getDescontoCentavos()),
                "freteGratis" => $promocao->isFreteGratis()
            ];
        }
        return [
            "promocoes" => $lista,
            "desconto" => Dinheiro::paraDecimal($this->totalCentavos),
            "freteGratis" => $this->freteGratis
        ];
    }

}
