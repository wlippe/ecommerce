<?php

namespace Controller;

use Utils\HttpRequest;
use Utils\HttpResponse;
use Utils\HttpStatus;
use Utils\Sanitizacao;

/**
 * Base dos controllers da API: leitura sanitizada dos parâmetros e respostas JSON padrão.
 * Login e CSRF já são conferidos pelo ControllerRoute antes de chegar aqui.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
abstract class ControllerPadrao {

    const MENSAGEM_ERRO_VALIDACAO = "Verifique os dados informados.";
    const MENSAGEM_NAO_ENCONTRADO = "Registro não encontrado.";

    private $request;
    private $response;

    public function __construct() {
        $this->request = new HttpRequest();
        $this->response = new HttpResponse();
    }

    protected function getRequest() {
        return $this->request;
    }

    protected function getResponse() {
        return $this->response;
    }

    /**
     * Parâmetro do corpo (JSON ou formulário) como texto limpo, ou null.
     */
    protected function getTexto($nome) {
        return Sanitizacao::texto($this->request->getParametro($nome));
    }

    protected function getInteiro($nome) {
        return Sanitizacao::inteiro($this->request->getParametro($nome));
    }

    protected function getDecimal($nome) {
        return Sanitizacao::decimal($this->request->getParametro($nome));
    }

    protected function getEmail($nome) {
        return Sanitizacao::email($this->request->getParametro($nome));
    }

    protected function getBooleano($nome) {
        return Sanitizacao::booleano($this->request->getParametro($nome));
    }

    /**
     * Parâmetro da query string (?nome=valor) como texto limpo, ou null.
     */
    protected function getQueryTexto($nome) {
        return Sanitizacao::texto($this->request->getQuery($nome));
    }

    protected function getQueryInteiro($nome) {
        return Sanitizacao::inteiro($this->request->getQuery($nome));
    }

    protected function responderSucesso($dados, $status = HttpStatus::OK, $meta = null) {
        $this->response->sucesso($dados, $status, $meta);
    }

    protected function responderCriado($dados) {
        $this->response->sucesso($dados, HttpStatus::CREATED);
    }

    protected function responderSemConteudo() {
        $this->response->semConteudo();
    }

    protected function responderErro($mensagem, $status = HttpStatus::BAD_REQUEST, $detalhes = null) {
        $this->response->erro($mensagem, $status, $detalhes);
    }

    /**
     * Responde 422 com o mapa campo => mensagem do Validate.
     */
    protected function responderErroValidacao($validate) {
        $this->response->erro(self::MENSAGEM_ERRO_VALIDACAO, HttpStatus::UNPROCESSABLE_ENTITY, $validate->getErrors());
    }

    protected function responderNaoEncontrado($mensagem = self::MENSAGEM_NAO_ENCONTRADO) {
        $this->response->erro($mensagem, HttpStatus::NOT_FOUND);
    }

}
