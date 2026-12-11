<?php

namespace Utils;

/**
 * Conversão entre valores PHP e JSON com as opções padrão do projeto.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class Json {

    /**
     * Converte o valor para JSON mantendo acentos. Lança JsonException se não conseguir.
     * Objetos só são serializados se implementarem JsonSerializable.
     */
    public static function encode($valor) {
        return json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * Converte o valor para JSON seguro dentro de um bloco application/ld+json: <, >, &, ' e " viram \uXXXX,
     * então um "</script>" num dado da loja não fecha o bloco. Lança JsonException se não conseguir.
     */
    public static function encodeHtml($valor) {
        return json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
    }

    /**
     * Envia o valor como download de um arquivo JSON indentado (o nome só mantém letras, números, ponto, hífen e sublinhado),
     * descartando a saída pendente do buffer do Ambiente para o corpo ser só o JSON. Lança JsonException se não conseguir converter.
     */
    public static function enviar($valor, $nomeArquivo) {
        $nome = preg_replace("/[^A-Za-z0-9._-]/", "", (string) $nomeArquivo);
        $corpo = json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        if (ob_get_level() > 0) {
            ob_clean();
        }
        if (!headers_sent()) {
            http_response_code(HttpStatus::OK);
            header("Content-Type: application/json; charset=utf-8");
            header("Content-Disposition: attachment; filename=\"" . $nome . "\"");
            header("Content-Length: " . strlen($corpo));
            header("Cache-Control: no-store");
        }
        echo $corpo;
    }

    /**
     * Converte o texto JSON em objetos (stdClass), nunca em array associativo.
     * Retorna null se o texto estiver vazio ou for inválido.
     */
    public static function decode($texto) {
        if (!is_string($texto) || trim($texto) === "") {
            return null;
        }
        $valor = json_decode($texto, false, 64);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }
        return $valor;
    }

}
