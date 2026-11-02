<?php

/**
 * Registra a função responsável por carregar as classes com namespace.
 * @author Walter Felipe Bachmann
 * @since 27 de Out. de 2026
 */

spl_autoload_register(function ($sClassName) {
    $sFileAdress = __DIR__ . "\\" . toSnakeCase($sClassName). ".php";
    $sFileAdress = str_replace("\\", DIRECTORY_SEPARATOR, $sFileAdress);
    require_once $sFileAdress;
});

/**
 * Processa o namespace para o padrão de nomeclatura adotada.
 */
function toSnakeCase($sClassName) {
    $aPath = explode("\\", $sClassName);
    foreach ($aPath as $key => $path) {
      $aPath[$key] = strtolower(lcfirst(preg_replace("/(?<!^)[A-Z]/", "_$0", $path)));
    }
    return implode("\\", $aPath);
}
