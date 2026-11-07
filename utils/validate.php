<?php

namespace Utils;

/**
 * Validações encadeáveis dos dados de entrada; guarda um erro por campo.
 * Os valores devem chegar já sanitizados e convertidos (ver Sanitizacao).
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class Validate {

    const SENHA_TAMANHO_MINIMO = 8;
    // O bcrypt só considera os primeiros 72 bytes da senha.
    const SENHA_BYTES_MAXIMO = 72;

    private $errors = [];

    /**
     * Retorna true se nenhuma validação falhou.
     */
    public function check() {
        return empty($this->errors);
    }

    /**
     * Retorna o mapa de erros encontrados: campo => mensagem.
     */
    public function getErrors() {
        return $this->errors;
    }

    /**
     * Adiciona um erro para o campo; mantém o primeiro erro caso o campo já tenha um.
     */
    public function addError($name, $mensagem) {
        if (!isset($this->errors[$name])) {
            $this->errors[$name] = $mensagem;
        }
        return $this;
    }

    /**
     * Valida se o valor foi informado (null, texto em branco e lista vazia não contam).
     */
    public function required($name, $value) {
        if ($this->isVazio($value)) {
            $this->addError($name, "O campo \"$name\" deve ser informado.");
        }
        return $this;
    }

    /**
     * Valida se é um e-mail válido. Valor vazio é ignorado (use required).
     */
    public function email($name, $value) {
        if ($this->isVazio($value)) {
            return $this;
        }
        if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            $this->addError($name, "O campo \"$name\" deve ser um e-mail válido.");
        }
        return $this;
    }

    /**
     * Valida a quantidade mínima de caracteres (texto) ou de elementos (lista).
     */
    public function min($name, $value, $min) {
        if (is_string($value) && mb_strlen($value) < $min) {
            $this->addError($name, "O campo \"$name\" deve ter no mínimo $min caracteres.");
        } else if (is_array($value) && count($value) < $min) {
            $this->addError($name, "O campo \"$name\" deve ter no mínimo $min elementos.");
        }
        return $this;
    }

    /**
     * Valida a quantidade máxima de caracteres (texto) ou de elementos (lista).
     */
    public function max($name, $value, $max) {
        if (is_string($value) && mb_strlen($value) > $max) {
            $this->addError($name, "O campo \"$name\" deve ter no máximo $max caracteres.");
        } else if (is_array($value) && count($value) > $max) {
            $this->addError($name, "O campo \"$name\" deve ter no máximo $max elementos.");
        }
        return $this;
    }

    /**
     * Valida o valor numérico mínimo. Valor vazio é ignorado (use required).
     */
    public function minValor($name, $value, $min) {
        if (is_numeric($value) && $value < $min) {
            $this->addError($name, "O campo \"$name\" deve ser maior ou igual a $min.");
        }
        return $this;
    }

    /**
     * Valida o valor numérico máximo. Valor vazio é ignorado (use required).
     */
    public function maxValor($name, $value, $max) {
        if (is_numeric($value) && $value > $max) {
            $this->addError($name, "O campo \"$name\" deve ser menor ou igual a $max.");
        }
        return $this;
    }

    /**
     * Valida cor no formato hexadecimal "#rrggbb". Valor vazio é ignorado (use required).
     */
    public function hexadecimal($name, $value) {
        if ($this->isVazio($value)) {
            return $this;
        }
        if (!preg_match("/^#[0-9a-fA-F]{6}$/", (string) $value)) {
            $this->addError($name, "O campo \"$name\" deve ser uma cor no formato #rrggbb.");
        }
        return $this;
    }

    /**
     * Valida celular com DDI e DDD, só dígitos (12 ou 13, ex.: 5547999999999). Valor vazio é ignorado (use required).
     */
    public function telefone($name, $value) {
        if ($this->isVazio($value)) {
            return $this;
        }
        if (!preg_match("/^[0-9]{12,13}$/", (string) $value)) {
            $this->addError($name, "Informe o número com DDI e DDD, ex.: +55 (47) 99999-9999.");
        }
        return $this;
    }

    /**
     * Valida se a senha tem de 8 caracteres a 72 bytes e ao menos uma letra maiúscula, uma minúscula e um número.
     */
    public function password($name, $value) {
        $senha = "";
        if (is_string($value)) {
            $senha = $value;
        }
        $senhaValida = mb_strlen($senha) >= self::SENHA_TAMANHO_MINIMO
            && strlen($senha) <= self::SENHA_BYTES_MAXIMO
            && preg_match("/[A-Z]/", $senha)
            && preg_match("/[a-z]/", $senha)
            && preg_match("/[0-9]/", $senha);

        if (!$senhaValida) {
            $this->addError($name, "O campo \"$name\" deve ter no mínimo " . self::SENHA_TAMANHO_MINIMO . " caracteres (até " . self::SENHA_BYTES_MAXIMO . "), com pelo menos uma letra maiúscula, uma letra minúscula e um número.");
        }
        return $this;
    }

    /**
     * Considera vazio: null, texto só com espaços e lista sem elementos.
     */
    private function isVazio($value) {
        if ($value === null) {
            return true;
        }
        if (is_string($value)) {
            return trim($value) === "";
        }
        if (is_array($value)) {
            return empty($value);
        }
        return false;
    }

}
