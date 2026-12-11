<?php

namespace Utils;

use const PROXIES_CONFIAVEIS;

/**
 * Acesso aos dados da requisição atual (método, URL, query, corpo POST/JSON e cabeçalhos).
 * Devolve os valores crus: quem lê deve passar pela Sanitizacao antes de usar.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class HttpRequest {

    const CONTENT_TYPE_JSON = "application/json";
    const PREFIXO_API = "/api";

    private $server;
    private $query;
    private $post;
    private $arquivos;
    private $corpo = null;
    private $json = null;
    private $jsonLido = false;

    /** Captura uma cópia dos superglobais da requisição atual. */
    public function __construct() {
        $this->server = $_SERVER;
        $this->query = $_GET;
        $this->post = $_POST;
        $this->arquivos = $_FILES;
    }

    /**
     * Retorna a lista de ArquivoUpload do campo, aceitando campo simples ou múltiplo (imagens[]).
     * Campos vazios (nenhum arquivo escolhido) são ignorados.
     */
    public function getArquivos($nome) {
        $lista = [];
        if (!isset($this->arquivos[$nome]["name"])) {
            return $lista;
        }

        $campo = $this->arquivos[$nome];
        if (!is_array($campo["name"])) {
            foreach (array_keys($campo) as $chave) {
                $campo[$chave] = [$campo[$chave]];
            }
        }

        foreach (array_keys($campo["name"]) as $indice) {
            if ((int) $campo["error"][$indice] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $arquivo = new ArquivoUpload();
            $arquivo->setNomeOriginal($campo["name"][$indice]);
            $arquivo->setCaminhoTemporario($campo["tmp_name"][$indice]);
            $arquivo->setTamanho($campo["size"][$indice]);
            $arquivo->setCodigoErro($campo["error"][$indice]);
            $lista[] = $arquivo;
        }
        return $lista;
    }

    /**
     * Retorna o método HTTP em maiúsculas ("GET", "POST"...), ou "" se não houver.
     */
    public function getMetodo() {
        if (!isset($this->server["REQUEST_METHOD"])) {
            return "";
        }
        return strtoupper((string) $this->server["REQUEST_METHOD"]);
    }

    /**
     * IP de quem fez a requisição. O X-Forwarded-For só vale quando quem conecta é um proxy de PROXIES_CONFIAVEIS;
     * nesse caso usa o último IP da lista, o que o próprio proxy acrescentou.
     */
    public function getIp() {
        $ip = $this->getIpConexao();
        $encaminhado = $this->getHeader("X-Forwarded-For");
        if ($encaminhado === null || !$this->isProxyConfiavel()) {
            return $ip;
        }

        $partes = explode(",", $encaminhado);
        $ultimo = trim($partes[count($partes) - 1]);
        if (filter_var($ultimo, FILTER_VALIDATE_IP) === false) {
            return $ip;
        }
        return $ultimo;
    }

    /**
     * Indica se a conexão é HTTPS, direto no servidor ou informada por um proxy confiável (X-Forwarded-Proto).
     */
    public function isHttps() {
        if (isset($this->server["HTTPS"]) && $this->server["HTTPS"] !== "" && strtolower($this->server["HTTPS"]) !== "off") {
            return true;
        }
        $protocolo = $this->getHeader("X-Forwarded-Proto");
        return $protocolo !== null && strtolower(trim($protocolo)) === "https" && $this->isProxyConfiavel();
    }

    /** IP de quem abriu a conexão com o servidor (REMOTE_ADDR), sem olhar cabeçalhos. */
    private function getIpConexao() {
        if (!isset($this->server["REMOTE_ADDR"])) {
            return "";
        }
        return (string) $this->server["REMOTE_ADDR"];
    }

    /** Indica se quem conectou é um dos proxies de PROXIES_CONFIAVEIS. */
    private function isProxyConfiavel() {
        return in_array($this->getIpConexao(), PROXIES_CONFIAVEIS, true);
    }

    /** Indica se o método da requisição é GET. */
    public function isGet() {
        return $this->getMetodo() === "GET";
    }

    /** Indica se o método da requisição é POST. */
    public function isPost() {
        return $this->getMetodo() === "POST";
    }

    /**
     * Retorna só o caminho da URL, sem query string e sem barra no final: "/admin/login".
     */
    public function getCaminho() {
        if (!isset($this->server["REQUEST_URI"])) {
            return "/";
        }

        $caminho = parse_url((string) $this->server["REQUEST_URI"], PHP_URL_PATH);
        if (!is_string($caminho) || $caminho === "") {
            return "/";
        }

        return "/" . trim(rawurldecode($caminho), "/");
    }

    /**
     * Retorna o caminho e a query string como vieram na URL, sem decodificar ("/admin/login?x=1"), para montar
     * redirecionamentos; nunca inclui protocolo nem host, mesmo que a requisição tenha vindo com a URL completa.
     */
    public function getCaminhoComQuery() {
        if (!isset($this->server["REQUEST_URI"])) {
            return "/";
        }

        $uri = (string) $this->server["REQUEST_URI"];
        $caminho = parse_url($uri, PHP_URL_PATH);
        if (!is_string($caminho) || !str_starts_with($caminho, "/")) {
            $caminho = "/";
        }
        $caminho = "/" . ltrim($caminho, "/");

        $query = parse_url($uri, PHP_URL_QUERY);
        if (is_string($query) && $query !== "") {
            return $caminho . "?" . $query;
        }
        return $caminho;
    }

    /**
     * Indica se a requisição é para a API (caminho começando em /api).
     */
    public function isApi() {
        $caminho = $this->getCaminho();
        return $caminho === self::PREFIXO_API || str_starts_with($caminho, self::PREFIXO_API . "/");
    }

    /**
     * Indica se quem chamou espera JSON: rota da API ou cabeçalho Accept com application/json ($http).
     * Formulário nativo do navegador pede text/html.
     */
    public function isEsperaJson() {
        if ($this->isApi()) {
            return true;
        }
        $accept = $this->getHeader("Accept");
        return $accept !== null && str_contains(strtolower($accept), self::CONTENT_TYPE_JSON);
    }

    /**
     * Retorna o parâmetro da query string (?nome=valor), ou null.
     */
    public function getQuery($nome) {
        if (!isset($this->query[$nome])) {
            return null;
        }
        return $this->query[$nome];
    }

    /**
     * Retorna o parâmetro do corpo: do JSON quando o Content-Type for JSON, senão do POST de formulário.
     */
    public function getParametro($nome) {
        if ($this->isJson()) {
            $json = $this->getJson();
            if (!is_object($json) || !property_exists($json, $nome)) {
                return null;
            }
            return $json->$nome;
        }

        if (!isset($this->post[$nome])) {
            return null;
        }
        return $this->post[$nome];
    }

    /**
     * Retorna o corpo cru da requisição (lido uma única vez).
     */
    public function getCorpo() {
        if ($this->corpo === null) {
            $corpo = file_get_contents("php://input");
            if ($corpo === false) {
                $corpo = "";
            }
            $this->corpo = $corpo;
        }
        return $this->corpo;
    }

    /**
     * Retorna o corpo JSON decodificado em objeto, ou null se não for JSON ou estiver inválido.
     */
    public function getJson() {
        if (!$this->jsonLido) {
            $this->jsonLido = true;
            if ($this->isJson()) {
                $this->json = Json::decode($this->getCorpo());
            }
        }
        return $this->json;
    }

    /**
     * Indica se o corpo passou do post_max_size: nesse caso o PHP descarta $_POST e $_FILES inteiros.
     */
    public function isCorpoExcedido() {
        $tamanho = (int) $this->getHeader("Content-Length");
        $limite = $this->converterBytes(ini_get("post_max_size"));
        return $limite > 0 && $tamanho > $limite;
    }

    /**
     * Converte o valor do php.ini ("8M", "512K", "1G") em bytes.
     */
    private function converterBytes($valor) {
        $texto = strtoupper(trim((string) $valor));
        $numero = (int) $texto;
        $sufixo = substr($texto, -1);
        if ($sufixo === "G") {
            return $numero * 1073741824;
        }
        if ($sufixo === "M") {
            return $numero * 1048576;
        }
        if ($sufixo === "K") {
            return $numero * 1024;
        }
        return $numero;
    }

    /** Indica se o corpo da requisição é JSON, pelo Content-Type. */
    public function isJson() {
        return $this->getContentType() === self::CONTENT_TYPE_JSON;
    }

    /**
     * Retorna o valor do cabeçalho ("Content-Type", "X-Token-Csrf"...), ou null.
     */
    public function getHeader($nome) {
        $chave = $this->getChaveServer($nome);
        if (!isset($this->server[$chave])) {
            return null;
        }
        return (string) $this->server[$chave];
    }

    /**
     * Retorna o Content-Type sem parâmetros e em minúsculas: "application/json".
     */
    public function getContentType() {
        $valor = $this->getHeader("Content-Type");
        if ($valor === null) {
            return "";
        }

        $partes = explode(";", $valor);
        return strtolower(trim($partes[0]));
    }

    /**
     * Converte o nome do cabeçalho na chave do $_SERVER: "X-Token" vira "HTTP_X_TOKEN".
     */
    private function getChaveServer($nome) {
        $chave = strtoupper(str_replace("-", "_", $nome));
        if ($chave === "CONTENT_TYPE" || $chave === "CONTENT_LENGTH") {
            return $chave;
        }
        return "HTTP_" . $chave;
    }

}
