<?php

namespace Utils;

use RuntimeException;

class HttpRequest {

    const JSON_CONTENT_TYPE = 'application/json';

    private $server;
    private $query;
    private $input;
    private $json;

    public function __construct($server, $query, $input, $json) {
        $this->server = $server;
        $this->query = $query;
        $this->input = $input;
        $this->json = $json;
    }

    public function method() {
        if (!isset($this->server['REQUEST_METHOD'])) {
            return '';
        }

        return strtoupper((string) $this->server['REQUEST_METHOD']);
    }

    public function body() {
        $body = file_get_contents($this->input);

        if ($body === false) {
            throw new RuntimeException('Unable to read the request body.');
        }

        return $body;
    }

    public function json() {
        if ($this->contentType() !== self::JSON_CONTENT_TYPE) {
            throw new RuntimeException('The request content type must be application/json.');
        }

        return $this->json->decode($this->body());
    }

    public function query($name) {
        if (!isset($this->query[$name])) {
            return null;
        }

        return $this->query[$name];
    }

    public function header($name) {
        $key = $this->serverKey($name);

        if (!isset($this->server[$key])) {
            return null;
        }

        return (string) $this->server[$key];
    }

    public function contentType() {
        $value = $this->header('Content-Type');

        if ($value === null) {
            return '';
        }

        $parts = explode(';', $value);

        return strtolower(trim($parts[0]));
    }

    private function serverKey($name) {
        $normalized = strtoupper(str_replace('-', '_', $name));

        if ($normalized === 'CONTENT_TYPE' || $normalized === 'CONTENT_LENGTH') {
            return $normalized;
        }

        return 'HTTP_' . $normalized;
    }
}
