<?php

namespace Utils;

use JsonException;
use LogicException;

/**
 * Envia as respostas JSON da API no formato padrão (RespostaSucesso / RespostaErro).
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class HttpResponse {

    const CONTENT_TYPE_JSON = "application/json; charset=UTF-8";
    const MENSAGEM_ERRO_INTERNO = "Ocorreu um erro inesperado. Tente novamente mais tarde.";

    private $enviada = false;

    /**
     * Responde sucesso com os dados; meta é opcional (paginação, totais...).
     */
    public function sucesso($dados, $status = HttpStatus::OK, $meta = null) {
        $resposta = new RespostaSucesso();
        $resposta->setData($dados);
        $resposta->setMeta($meta);
        $this->enviar($resposta, $status);
    }

    /**
     * Responde erro com mensagem genérica ao usuário; details é opcional (ex.: erros do Validate).
     */
    public function erro($mensagem, $status = HttpStatus::INTERNAL_SERVER_ERROR, $detalhes = null) {
        $resposta = new RespostaErro();
        $resposta->setCode($status);
        $resposta->setMessage($mensagem);
        $resposta->setDetails($detalhes);
        $this->enviar($resposta, $status);
    }

    /**
     * Responde 204 sem corpo.
     */
    public function semConteudo() {
        $this->enviar(null, HttpStatus::NO_CONTENT);
    }

    /**
     * Define um cabeçalho, se ainda for possível enviar cabeçalhos.
     */
    public function setHeader($nome, $valor) {
        if (!headers_sent()) {
            header($nome . ": " . $valor);
        }
    }

    /**
     * Serializa o objeto de resposta e envia com o status; só pode ser chamado uma vez por requisição.
     */
    private function enviar($resposta, $status) {
        if ($this->enviada) {
            throw new LogicException("A resposta já foi enviada.");
        }
        $this->enviada = true;

        $corpo = "";
        if ($status !== HttpStatus::NO_CONTENT) {
            try {
                $corpo = Json::encode($resposta);
            } catch (JsonException $ex) {
                Log::erro("Erro ao serializar a resposta em JSON", $ex);
                $status = HttpStatus::INTERNAL_SERVER_ERROR;
                $erro = new RespostaErro();
                $erro->setCode($status);
                $erro->setMessage(self::MENSAGEM_ERRO_INTERNO);
                $corpo = Json::encode($erro);
            }
        }

        if (!headers_sent()) {
            http_response_code($status);
            header("Content-Type: " . self::CONTENT_TYPE_JSON);
            header("X-Content-Type-Options: nosniff");
            header("Cache-Control: no-store");
        }
        echo $corpo;
    }

}
