<?php

/**
 * Ponto de entrada único da aplicação: só chama as classes que configuram o ambiente e processa a rota pedida.
 * @author Walter Felipe Bachmann
 * @since 27/10/2026
 */

// Classe que configura o ambiente (buffer de saída, fuso horário e servidor local).
use Utils\Ambiente;
// Classe que controla a sessão do usuário.
use Utils\Sessao;
// Classe que captura avisos, exceções e erros fatais.
use Utils\TratamentoErro;
// Classe que grava e entrega as imagens enviadas.
use Utils\Upload;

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

// Entrega as imagens enviadas (/uploads/...: produtos e logo), guardadas em DIR_UPLOADS, fora da pasta do Git.
if (Upload::entregar()) {
    // Encerra o script: a imagem já foi enviada.
    return;
}

// Liga o buffer de saída e define o fuso horário.
Ambiente::configurar();
// Registra os tratadores globais de erro.
TratamentoErro::registrar();
// Retoma a sessão se o navegador mandou o cookie.
Sessao::retomar();

// Declara as rotas e processa a requisição.
require_once "web.php";
