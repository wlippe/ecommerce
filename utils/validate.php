<?php

namespace Utils;

/**
 * Classe de validações.
 * @author Walter Felipe Bachmann
 */
class Validate {

    private array $errors = [];

    /**
     * Função que verifica se existem erros.
     */
    public function check() {
        $errors = $this->getErrors();
        if (!empty($errors)) {
            return false;
        }
        return true;
    }

    /**
     * Função que retorna a lista de erros encontrados.
     */
    public function getErrors() {
        return $this->errors;
    }

    /**
     * Adiciona um erro na lista de erros.
     */
    public function addError(string $name, string $mensagem) {
        $this->errors[$name] = $mensagem;
    }

    /**
     * Função que valida se o valor foi informado.
     */
    public function required($name, $value) {
        if (emBranco($value)) {
            $this->addError($name, "O campo \"$name\" deve ser informado.");
        }
        return $this;
    }

    /**
     * Função que valida se é um email válido "exemple@example.com".
     */
    public function email(string $name, string $value) {
        // Padrão de expressão regular para validar o formato do e-mail
        $padrao = '/^[a-zA-Z0-9._-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/';
        // Verifica se o e-mail corresponde ao padrão
        if (!preg_match($padrao, $value)) {
            // Não é um e-mail válido
            $this->addError($name, "O campo \"$name\" deve ser um email válido.");
        }
        return $this;
    }

    /**
     * Função que valida uma quantidade mínima de caracteres.
     */
    public function min(string $name, $value, int $min) {
        if (is_string($value) && mb_strlen($value) < $min) {
            $this->addError($name, "O campo \"$name\" deve ter no mínimo $min caracteres.");
        } else if (is_array($value) && count($value) < $min) {
            $this->addError($name, "O campo \"$name\" deve ter no mínimo $min elementos.");
        }
        return $this;
    }

    /**
     * Função que valida uma quantidade máxima de caracteres.
     */
    public function max(string $name, $value, int $max) {
        if (is_string($value) && mb_strlen($value) > $max) {
            $this->addError($name, "O campo \"$name\" deve ter no máximo $max caracteres.");
        } else if (is_array($value) && count($value) > $max) {
            $this->addError($name, "O campo \"$name\" deve ter no máximo $max elementos.");
        }
        return $this;
    }

    /**
     * Função que valida se a senha atente os requisitos de segurança.
     */
    public function password($name, $value) {
        $senhaValida = true;

        // Verifica o comprimento da senha
        if (strlen($value) < 8) {
            $senhaValida = false;
        }

        // Verifica se há pelo menos uma letra maiúscula
        if (!preg_match('/[A-Z]/', $value)) {
            $senhaValida = false;
        }

        // Verifica se há pelo menos uma letra minúscula
        if (!preg_match('/[a-z]/', $value)) {
            $senhaValida = false;
        }

        // Verifica se há pelo menos um dígito
        if (!preg_match('/[0-9]/', $value)) {
            $senhaValida = false;
        }

        // Se a senha não for válida, adiciona o erro na lista.
        if (!$senhaValida) {
            $this->addError($name, "O campo \"$name\" deve ter no mínimo 8 dígitos e deve conter pelo menos uma letra maíuscula, uma letra minúscula e um número.");
        }

        return $this;
    }

}
