<?php

namespace Utils;

/**
 * Hash de senhas e geração/comparação de tokens seguros.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class Criptografia {

    const TOKEN_BYTES = 32;

    /**
     * Gera o hash da senha para gravar no banco (password_hash com o algoritmo padrão do PHP).
     */
    public static function gerarHash($senha) {
        return password_hash((string) $senha, PASSWORD_DEFAULT);
    }

    /**
     * Confere a senha digitada com o hash gravado. Hash vazio ou inválido retorna false.
     */
    public static function verificarSenha($senha, $hash) {
        if (!is_string($hash) || $hash === "") {
            return false;
        }
        return password_verify((string) $senha, $hash);
    }

    /**
     * Gasta o mesmo tempo de verificarSenha sem senha cadastrada (e-mail inexistente), para o tempo de resposta não
     * revelar quais e-mails existem. Gera um hash com o algoritmo e o custo atuais, os mesmos das senhas gravadas.
     */
    public static function simularVerificacao($senha) {
        password_hash((string) $senha, PASSWORD_DEFAULT);
    }

    /**
     * Indica se o hash foi gerado com algoritmo/custo antigo e deve ser refeito após o login.
     */
    public static function precisaNovoHash($hash) {
        return password_needs_rehash($hash, PASSWORD_DEFAULT);
    }

    /**
     * Gera um token aleatório em hexadecimal (CSRF, nome de arquivo, recuperação de senha).
     */
    public static function gerarToken($bytes = self::TOKEN_BYTES) {
        return bin2hex(random_bytes($bytes));
    }

    /**
     * Hash SHA-256 de um token para guardar no banco (o token em si só fica com o usuário).
     */
    public static function hashToken($token) {
        return hash("sha256", (string) $token);
    }

    /**
     * Compara dois tokens em tempo constante, evitando ataque de tempo.
     */
    public static function compararToken($esperado, $recebido) {
        if (!is_string($esperado) || !is_string($recebido) || $esperado === "") {
            return false;
        }
        return hash_equals($esperado, $recebido);
    }

}
