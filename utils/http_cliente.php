<?php

namespace Utils;

use Throwable;

/**
 * Chamadas HTTPS a APIs externas por cURL, com JSON de ida e volta, timeouts e TLS sempre verificado.
 * Guarda o resultado da última chamada (status, corpo decodificado e se houve falha de transporte). Os cabeçalhos
 * (tokens) nunca vão para o log; o log registra só o host e o erro.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class HttpCliente {

    const SEGUNDOS_CONEXAO = 5;
    const SEGUNDOS_TOTAL = 10;
    const METODO_GET = "GET";
    const METODO_POST = "POST";

    private $status = 0;
    private $corpo = null;
    private $erro = false;
    private $segundosConexao = self::SEGUNDOS_CONEXAO;
    private $segundosTotal = self::SEGUNDOS_TOTAL;

    /**
     * Troca os limites de tempo (conexão e total, em segundos) para as próximas chamadas; consultas rápidas usam menos.
     */
    public function setTempoLimite($segundosConexao, $segundosTotal) {
        $this->segundosConexao = (int) $segundosConexao;
        $this->segundosTotal = (int) $segundosTotal;
        return $this;
    }

    /**
     * Status HTTP da última resposta (0 se nem houve resposta).
     */
    public function getStatus() {
        return $this->status;
    }

    /**
     * Corpo da última resposta decodificado (objetos stdClass ou lista), ou null se vazio ou fora do JSON.
     */
    public function getCorpo() {
        return $this->corpo;
    }

    /**
     * A última chamada falhou no transporte (DNS, conexão, TLS, timeout): não há status nem corpo.
     */
    public function isErro() {
        return $this->erro;
    }

    /**
     * Resposta recebida com status 2xx.
     */
    public function isSucesso() {
        return !$this->erro && $this->status >= 200 && $this->status < 300;
    }

    /** GET em $url; retorna isSucesso(). */
    public function getJson($url, $cabecalhos = []) {
        return $this->enviar(self::METODO_GET, $url, null, $cabecalhos);
    }

    /**
     * Envia $dados (valor aceito pelo Json::encode) como corpo JSON. Retorna isSucesso().
     */
    public function postJson($url, $dados, $cabecalhos = []) {
        try {
            $corpo = Json::encode($dados);
        } catch (Throwable $ex) {
            $this->limpar();
            $this->erro = true;
            Log::erro("HttpCliente: não foi possível montar o JSON para " . $this->getHost($url), $ex);
            return false;
        }
        return $this->enviar(self::METODO_POST, $url, $corpo, $cabecalhos);
    }

    /**
     * POST sem corpo (APIs que pedem a requisição vazia, como o estorno total do Mercado Pago). Retorna isSucesso().
     */
    public function postSemCorpo($url, $cabecalhos = []) {
        return $this->enviar(self::METODO_POST, $url, null, $cabecalhos);
    }

    /**
     * Faz a chamada só por HTTPS, sem seguir redirecionamentos. Sem curl.cainfo no php.ini, no Windows usa os certificados
     * do próprio sistema (a verificação continua ligada).
     */
    private function enviar($metodo, $url, $corpo, $cabecalhos) {
        $this->limpar();
        if (!function_exists("curl_init")) {
            $this->erro = true;
            Log::erro("HttpCliente: a extensão curl do PHP não está ativa.");
            return false;
        }

        $todos = ["Accept: application/json"];
        if ($corpo !== null) {
            $todos[] = "Content-Type: application/json";
        }
        foreach ($cabecalhos as $cabecalho) {
            $todos[] = $cabecalho;
        }

        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $metodo);
        curl_setopt($curl, CURLOPT_HTTPHEADER, $todos);
        curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, $this->segundosConexao);
        curl_setopt($curl, CURLOPT_TIMEOUT, $this->segundosTotal);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($curl, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($curl, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
        if ($this->isUsarCertificadosDoSistema()) {
            curl_setopt($curl, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
        }
        if ($corpo !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $corpo);
        }

        $resposta = curl_exec($curl);
        if ($resposta === false) {
            $this->erro = true;
            Log::erro("HttpCliente: falha ao chamar " . $this->getHost($url) . " (cURL " . curl_errno($curl) . ": " . curl_error($curl) . ")");
            return false;
        }
        $this->status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $this->corpo = Json::decode($resposta);
        return $this->isSucesso();
    }

    /** Zera o resultado da chamada anterior. */
    private function limpar() {
        $this->status = 0;
        $this->corpo = null;
        $this->erro = false;
    }

    /** No Windows sem curl.cainfo configurado, o cURL precisa usar os certificados do sistema. */
    private function isUsarCertificadosDoSistema() {
        $caminho = ini_get("curl.cainfo");
        return PHP_OS_FAMILY === "Windows" && defined("CURLSSLOPT_NATIVE_CA") && ($caminho === false || $caminho === "");
    }

    /**
     * Só o host da URL, para o log não levar caminho nem parâmetros.
     */
    private function getHost($url) {
        $host = parse_url($url, PHP_URL_HOST);
        if (!is_string($host)) {
            return "(endereço inválido)";
        }
        return $host;
    }

}
