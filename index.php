<?php

/**
 * Ponto de entrada único da aplicação: só chama as classes que configuram o ambiente e processa a rota pedida.
 * @author Walter Felipe Bachmann
 * @since 27/10/2026
 */

// Classe que configura o ambiente (buffer de saída, fuso horário, cabeçalhos de segurança, HTTPS e servidor local).
use Utils\Ambiente;
// Classe que controla a sessão do usuário.
use Utils\Sessao;
// Classe que captura avisos, exceções e erros fatais.
use Utils\TratamentoErro;

// Carrega as constantes de configuração do site (banco, fuso, e-mail...).
require_once "config.php";
// Carrega a classe que inclui os arquivos das classes pelo namespace.
require_once "autoloader.php";

// Registra o carregamento automático das classes.
Autoloader::registrar();

// No servidor embutido do PHP, deixa o próprio servidor entregar os arquivos de public/ (o return precisa ficar aqui).
if (Ambiente::isArquivoPublico()) {
    // Encerra o script sem resposta da aplicação: o servidor embutido entrega o arquivo pedido.
    return false;
}

// Liga o buffer de saída, define o fuso horário e envia os cabeçalhos de segurança.
Ambiente::configurar();
// Registra os tratadores globais de erro.
TratamentoErro::registrar();

// Com FORCAR_HTTPS no config.php, manda a requisição HTTP para a mesma URL em HTTPS.
if (Ambiente::redirecionarHttps()) {
    // Encerra o script: o navegador repete a requisição em HTTPS.
    return;
}

// Retoma a sessão se o navegador mandou o cookie.
Sessao::retomar();

// Declara as rotas e processa a requisição.
require_once "web.php";
