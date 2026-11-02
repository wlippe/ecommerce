<?php

/**
 * Carrega as classes do projeto: Namespace\NomeClasse vira namespace/nome_classe.php.
 * @author Walter Felipe Bachmann
 * @since 27/10/2026
 */
class Autoloader {

    const NAMESPACES = ["Controller", "Model", "Persistencia", "Utils"];

    /**
     * Registra o carregamento automático no PHP.
     */
    public static function registrar() {
        spl_autoload_register(self::carregar(...));
    }

    /**
     * Inclui o arquivo da classe; ignora namespaces de fora do projeto e nomes inválidos.
     */
    public static function carregar($classe) {
        $partes = explode("\\", $classe);
        if (count($partes) !== 2 || !in_array($partes[0], self::NAMESPACES, true)) {
            return;
        }
        if (!preg_match("/^[A-Za-z0-9]+$/", $partes[1])) {
            return;
        }

        $arquivo = __DIR__ . "/" . self::toSnakeCase($partes[0]) . "/" . self::toSnakeCase($partes[1]) . ".php";
        if (is_file($arquivo)) {
            require_once $arquivo;
        }
    }

    /**
     * Converte PascalCase em snake_case minúsculo: "PersistenciaCor" vira "persistencia_cor".
     */
    private static function toSnakeCase($nome) {
        return strtolower(preg_replace("/(?<!^)[A-Z]/", "_$0", $nome));
    }

}
