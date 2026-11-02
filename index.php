<?php

/**
 * Ponto de entrada único da aplicação: configura o ambiente e processa a rota pedida.
 * @author Walter Felipe Bachmann
 * @since 27/10/2026
 */

use Utils\Sessao;
use Utils\TratamentoErro;

// Buffer de saída: em caso de erro, o TratamentoErro descarta a saída parcial e responde do zero.
ob_start();

require_once __DIR__ . "/config.php";
require_once __DIR__ . "/autoloader.php";

date_default_timezone_set(TIMEZONE);
Autoloader::registrar();
TratamentoErro::registrar();
Sessao::retomar();

require_once __DIR__ . "/web.php";
