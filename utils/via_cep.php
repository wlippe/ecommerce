<?php

namespace Utils;

use JsonSerializable;
use Model\ModelPedido;
use ReturnTypeWillChange;

/**
 * Consulta do endereço pelo CEP no ViaCEP (https://viacep.com.br/ws/<cep>/json/), sem chave, pelo HttpCliente com tempo
 * limite curto. Guarda o endereço da última consulta (logradouro, bairro, cidade e UF), que é o próprio JSON devolvido à
 * tela; nada da consulta vai para o Log além do host em falha de transporte.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ViaCep implements JsonSerializable {

    const URL = "https://viacep.com.br/ws/";
    const SEGUNDOS_CONEXAO = 3;
    const SEGUNDOS_TOTAL = 5;
    const ENCONTRADO = 1;
    const NAO_ENCONTRADO = 0;

    private $cep;
    private $logradouro;
    private $bairro;
    private $cidade;
    private $uf;

    /** CEP da consulta. */
    public function getCep() {
        return $this->cep;
    }

    /** Logradouro encontrado. */
    public function getLogradouro() {
        return $this->logradouro;
    }

    /** Bairro encontrado. */
    public function getBairro() {
        return $this->bairro;
    }

    /** Cidade encontrada. */
    public function getCidade() {
        return $this->cidade;
    }

    /** UF encontrada. */
    public function getUf() {
        return $this->uf;
    }

    /**
     * Consulta o CEP (8 dígitos, já conferido). Devolve ENCONTRADO (endereço preenchido), NAO_ENCONTRADO (o ViaCEP não
     * conhece o CEP) ou null se o serviço não respondeu como esperado.
     */
    public function consultar($cep) {
        $this->cep = $cep;
        $this->logradouro = null;
        $this->bairro = null;
        $this->cidade = null;
        $this->uf = null;

        $cliente = new HttpCliente();
        $cliente->setTempoLimite(self::SEGUNDOS_CONEXAO, self::SEGUNDOS_TOTAL);
        $cliente->getJson(self::URL . rawurlencode((string) $cep) . "/json/");
        if ($cliente->isErro()) {
            return null;
        }
        $corpo = $cliente->getCorpo();
        // O ViaCEP responde 200 com {"erro": true} (ou "true") quando o CEP não existe.
        if ($cliente->isSucesso() && is_object($corpo) && isset($corpo->erro)) {
            return self::NAO_ENCONTRADO;
        }
        if (!$cliente->isSucesso() || !is_object($corpo)) {
            Log::erro("ViaCEP respondeu fora do esperado (HTTP " . $cliente->getStatus() . ").");
            return null;
        }

        $this->logradouro = $this->lerTexto($corpo, "logradouro", ModelPedido::TAMANHO_LOGRADOURO);
        $this->bairro = $this->lerTexto($corpo, "bairro", ModelPedido::TAMANHO_BAIRRO);
        $this->cidade = $this->lerTexto($corpo, "localidade", ModelPedido::TAMANHO_CIDADE);
        $uf = $this->lerTexto($corpo, "uf", 2);
        if ($uf !== null && ModelPedido::isUfValida(strtoupper($uf))) {
            $this->uf = strtoupper($uf);
        }
        return self::ENCONTRADO;
    }

    /**
     * Campo de texto da resposta, limpo e cortado no tamanho da coluna do pedido; null se ausente ou vazio.
     */
    private function lerTexto($corpo, $campo, $tamanho) {
        if (!isset($corpo->$campo)) {
            return null;
        }
        $texto = Sanitizacao::texto($corpo->$campo);
        if ($texto === null) {
            return null;
        }
        return mb_substr($texto, 0, $tamanho);
    }

    /**
     * Formato da API: {cep, logradouro, bairro, cidade, uf} (campos ausentes vêm null; CEP geral de cidade não tem rua).
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "cep" => $this->cep,
            "logradouro" => $this->logradouro,
            "bairro" => $this->bairro,
            "cidade" => $this->cidade,
            "uf" => $this->uf
        ];
    }

}
