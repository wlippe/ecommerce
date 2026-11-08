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
     * Valida o CPF só com dígitos (11) e os dois dígitos verificadores; sequências repetidas (111...) são recusadas.
     * Valor vazio é ignorado (use required). O CPF nunca entra na mensagem.
     */
    public function cpf($name, $value) {
        if ($this->isVazio($value)) {
            return $this;
        }
        if (!$this->isCpfValido((string) $value)) {
            $this->addError($name, "Informe um CPF válido.");
        }
        return $this;
    }

    /**
     * Valida o CNPJ só com dígitos (14) e os dois dígitos verificadores; sequências repetidas são recusadas.
     * Valor vazio é ignorado (use required).
     */
    public function cnpj($name, $value) {
        if ($this->isVazio($value)) {
            return $this;
        }
        if (!$this->isCnpjValido((string) $value)) {
            $this->addError($name, "Informe um CNPJ válido.");
        }
        return $this;
    }

    /**
     * Valida CPF (11 dígitos) ou CNPJ (14 dígitos), só com dígitos, conforme o tamanho. Valor vazio é ignorado (use required).
     */
    public function documento($name, $value) {
        if ($this->isVazio($value)) {
            return $this;
        }
        $documento = (string) $value;
        if (strlen($documento) === 14) {
            return $this->cnpj($name, $documento);
        }
        if (strlen($documento) !== 11 || !$this->isCpfValido($documento)) {
            $this->addError($name, "Informe um CPF ou CNPJ válido.");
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
     * Confere os dois dígitos verificadores do CPF (módulo 11).
     */
    private function isCpfValido($cpf) {
        if (preg_match("/^\d{11}$/", $cpf) !== 1 || preg_match("/^(\d)\\1{10}$/", $cpf) === 1) {
            return false;
        }
        for ($posicao = 9; $posicao <= 10; $posicao++) {
            $soma = 0;
            for ($indice = 0; $indice < $posicao; $indice++) {
                $soma += (int) $cpf[$indice] * ($posicao + 1 - $indice);
            }
            $digito = ($soma * 10) % 11 % 10;
            if ($digito !== (int) $cpf[$posicao]) {
                return false;
            }
        }
        return true;
    }

    /**
     * Confere os dois dígitos verificadores do CNPJ (módulo 11, pesos de 2 a 9).
     */
    private function isCnpjValido($cnpj) {
        if (preg_match("/^\d{14}$/", $cnpj) !== 1 || preg_match("/^(\d)\\1{13}$/", $cnpj) === 1) {
            return false;
        }
        for ($posicao = 12; $posicao <= 13; $posicao++) {
            $soma = 0;
            $peso = $posicao - 7;
            for ($indice = 0; $indice < $posicao; $indice++) {
                $soma += (int) $cnpj[$indice] * $peso;
                $peso--;
                if ($peso < 2) {
                    $peso = 9;
                }
            }
            $digito = 11 - $soma % 11;
            if ($digito >= 10) {
                $digito = 0;
            }
            if ($digito !== (int) $cnpj[$posicao]) {
                return false;
            }
        }
        return true;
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
