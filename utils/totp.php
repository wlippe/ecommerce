<?php

namespace Utils;

use Throwable;

/**
 * Código de verificação em duas etapas (TOTP, RFC 6238: HMAC-SHA1, 6 dígitos, passo de 30 segundos), sem biblioteca.
 * O segredo vai ao banco cifrado com sodium_crypto_secretbox e a CHAVE_TOTP do config.php (64 caracteres hexadecimais).
 * @author Walter Felipe Bachmann
 * @since 09/11/2026
 */
class Totp {

    const BYTES_SEGREDO = 20;
    const DIGITOS = 6;
    const PERIODO = 30;
    const JANELA = 1;
    const ALFABETO_BASE32 = "ABCDEFGHIJKLMNOPQRSTUVWXYZ234567";
    const CONSTANTE_CHAVE = "CHAVE_TOTP";

    /**
     * Segredo novo: 20 bytes aleatórios em Base32, sem "=" no final (o formato que os aplicativos autenticadores leem).
     */
    public static function gerarSegredo() {
        return self::codificarBase32(random_bytes(self::BYTES_SEGREDO));
    }

    /**
     * Passo de 30 segundos do relógio do servidor (contador da RFC 6238).
     */
    public static function getPassoAtual() {
        return intdiv(time(), self::PERIODO);
    }

    /**
     * Código do segredo (Base32) no passo informado, com zeros à esquerda; null se o segredo for inválido.
     */
    public static function calcularCodigo($segredo, $passo, $digitos = self::DIGITOS) {
        $chave = self::decodificarBase32($segredo);
        if ($chave === null) {
            return null;
        }
        $hash = hash_hmac("sha1", pack("J", (int) $passo), $chave, true);
        $deslocamento = ord($hash[strlen($hash) - 1]) & 0x0F;
        $numero = ((ord($hash[$deslocamento]) & 0x7F) << 24)
            | (ord($hash[$deslocamento + 1]) << 16)
            | (ord($hash[$deslocamento + 2]) << 8)
            | ord($hash[$deslocamento + 3]);
        return str_pad((string) ($numero % (10 ** $digitos)), $digitos, "0", STR_PAD_LEFT);
    }

    /**
     * Confere o código de 6 dígitos no passo atual e em um passo antes e depois (relógio do celular adiantado ou atrasado).
     * Devolve o passo aceito, ou null; passo igual ou anterior ao último aceito é recusado (o mesmo código não vale duas vezes).
     */
    public static function conferirCodigo($segredo, $codigo, $ultimoPasso) {
        if (!self::isFormatoCodigo($codigo)) {
            return null;
        }
        $atual = self::getPassoAtual();
        $aceito = null;
        for ($passo = $atual - self::JANELA; $passo <= $atual + self::JANELA; $passo++) {
            $esperado = self::calcularCodigo($segredo, $passo);
            // Confere todos os passos, sem parar no primeiro, para o tempo não variar com o resultado.
            $confere = $esperado !== null && hash_equals($esperado, $codigo);
            if ($confere && $aceito === null && ($ultimoPasso === null || $passo > (int) $ultimoPasso)) {
                $aceito = $passo;
            }
        }
        return $aceito;
    }

    /** Confere se o código tem exatamente os dígitos esperados. */
    public static function isFormatoCodigo($codigo) {
        return is_string($codigo) && preg_match("/^[0-9]{" . self::DIGITOS . "}$/", $codigo) === 1;
    }

    /**
     * Endereço otpauth:// lido pelo aplicativo autenticador (vai no QR Code): loja como emissor e e-mail como conta.
     */
    public static function montarUri($emissor, $conta, $segredo) {
        $emissor = trim(str_replace(":", "", (string) $emissor));
        return "otpauth://totp/" . rawurlencode($emissor) . ":" . rawurlencode((string) $conta)
            . "?secret=" . $segredo
            . "&issuer=" . rawurlencode($emissor)
            . "&algorithm=SHA1&digits=" . self::DIGITOS . "&period=" . self::PERIODO;
    }

    /**
     * Segredo em grupos de 4 caracteres, para digitar à mão no aplicativo.
     */
    public static function agrupar($segredo) {
        return implode(" ", str_split((string) $segredo, 4));
    }

    /**
     * Indica se a CHAVE_TOTP está no config.php com 32 bytes em hexadecimal e se a extensão sodium está ativa.
     */
    public static function isChaveConfigurada() {
        if (!defined(self::CONSTANTE_CHAVE) || !function_exists("sodium_crypto_secretbox")) {
            return false;
        }
        $chave = constant(self::CONSTANTE_CHAVE);
        return is_string($chave) && preg_match("/^[0-9a-fA-F]{" . (SODIUM_CRYPTO_SECRETBOX_KEYBYTES * 2) . "}$/", $chave) === 1;
    }

    /**
     * Cifra o segredo para o banco: base64 do nonce aleatório + texto cifrado. null sem a chave.
     */
    public static function cifrar($segredo) {
        $chave = self::getChave();
        if ($chave === null) {
            return null;
        }
        try {
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $cifrado = sodium_crypto_secretbox((string) $segredo, $nonce, $chave);
            sodium_memzero($chave);
            return base64_encode($nonce . $cifrado);
        } catch (Throwable $ex) {
            return null;
        }
    }

    /**
     * Decifra o segredo gravado por cifrar; null sem a chave, com a chave errada ou com o valor adulterado.
     */
    public static function decifrar($cifrado) {
        $chave = self::getChave();
        if ($chave === null || !is_string($cifrado)) {
            return null;
        }
        $dados = base64_decode($cifrado, true);
        if ($dados === false || strlen($dados) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            return null;
        }
        try {
            $nonce = substr($dados, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $segredo = sodium_crypto_secretbox_open(substr($dados, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $chave);
            sodium_memzero($chave);
        } catch (Throwable $ex) {
            return null;
        }
        if ($segredo === false) {
            return null;
        }
        return $segredo;
    }

    /** Codifica bytes em Base32 sem preenchimento. */
    public static function codificarBase32($bytes) {
        $bits = "";
        foreach (str_split((string) $bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, "0", STR_PAD_LEFT);
        }
        $texto = "";
        foreach (str_split($bits, 5) as $grupo) {
            $texto .= self::ALFABETO_BASE32[bindec(str_pad($grupo, 5, "0", STR_PAD_RIGHT))];
        }
        return $texto;
    }

    /**
     * Base32 (maiúsculas ou minúsculas, sem espaços e sem "=") para bytes; caractere fora do alfabeto devolve null.
     */
    public static function decodificarBase32($texto) {
        $texto = strtoupper((string) $texto);
        if ($texto === "" || preg_match("/^[A-Z2-7]+$/", $texto) !== 1) {
            return null;
        }
        $bits = "";
        foreach (str_split($texto) as $caractere) {
            $bits .= str_pad(decbin(strpos(self::ALFABETO_BASE32, $caractere)), 5, "0", STR_PAD_LEFT);
        }
        $bytes = "";
        foreach (str_split($bits, 8) as $grupo) {
            if (strlen($grupo) === 8) {
                $bytes .= chr(bindec($grupo));
            }
        }
        return $bytes;
    }

    /** Chave binária de cifra do config.php, ou null se ausente ou inválida. */
    private static function getChave() {
        if (!self::isChaveConfigurada()) {
            return null;
        }
        return hex2bin(constant(self::CONSTANTE_CHAVE));
    }

}
