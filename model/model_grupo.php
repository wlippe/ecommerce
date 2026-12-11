<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\Dinheiro;

/**
 * Uma linha agrupada de um relatório (não é tabela): nome do grupo (categoria, cor, tamanho ou situação), quantidade (peças ou
 * devoluções) e valor em centavos (null quando o grupo não tem valor).
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ModelGrupo implements JsonSerializable {

    private $nome;
    private $quantidade = 0;
    private $valor = null;

    /** Retorna o nome. */
    public function getNome() {
        return $this->nome;
    }

    /** Define o nome. */
    public function setNome($nome) {
        $this->nome = $nome;
        return $this;
    }

    /** Retorna a quantidade. */
    public function getQuantidade() {
        return $this->quantidade;
    }

    /** Define a quantidade. */
    public function setQuantidade($quantidade) {
        $this->quantidade = (int) $quantidade;
        return $this;
    }

    /** Retorna o valor. */
    public function getValor() {
        return $this->valor;
    }

    /** Define o valor em centavos, mantendo null quando não se aplica. */
    public function setValor($valor) {
        if ($valor !== null) {
            $valor = (int) $valor;
        }
        $this->valor = $valor;
        return $this;
    }

    /**
     * Formato da API: {nome, quantidade, valor (reais, ou null)}.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $valor = null;
        if ($this->valor !== null) {
            $valor = Dinheiro::paraDecimal($this->valor);
        }
        return ["nome" => $this->nome, "quantidade" => $this->quantidade, "valor" => $valor];
    }

}
