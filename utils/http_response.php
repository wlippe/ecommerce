<?php

namespace Utils;

use LogicException;

class HttpResponse {

    private $json;
    private bool $sent;
    
    const CONTENT_TYPE = 'application/json; charset=UTF-8';

    public function __construct($json) {
        $this->json = $json;
        $this->sent = false;
    }

    public function header($name, $value) {
        if (headers_sent()) {
            return;
        }

        header($name . ': ' . $value);
    }

    public function success($data, $status = HttpStatus::OK, $meta = []) {
        $payload = ['data' => $data];

        if (count($meta) > 0) {
            $payload['meta'] = $meta;
        }

        $this->json($payload, $status);
    }

    public function error($message, $status = HttpStatus::INTERNAL_SERVER_ERROR, $details = []) {
        $error = [
            'code' => $status,
            'message' => $message,
        ];

        if (count($details) > 0) {
            $error['details'] = $details;
        }

        $this->json(['error' => $error], $status);
    }

    public function json($payload, $status = HttpStatus::OK) {
        if ($this->sent) {
            throw new LogicException('The response has already been sent.');
        }

        $this->sent = true;

        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: ' . self::CONTENT_TYPE);
        }

        if ($status === HttpStatus::NO_CONTENT) {
            return;
        }

        echo $this->json->encode($payload);
    }
}
