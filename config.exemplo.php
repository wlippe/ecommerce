<?php

/**
 * Modelo do config.php: copie para config.php e preencha com os dados do ambiente.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */

const DIR_ROOT = __DIR__;
// Pasta das imagens enviadas (produtos e logo), sem barra no final. Em produção, deixe FORA da pasta atualizada
// pelo Git, senão uma implantação pode apagar as imagens. Ex.: dirname(__DIR__) . "/uploads".
const DIR_UPLOADS = __DIR__ . "/uploads";

// Pasta dos logs de erro, sem barra no final. Em produção, também FORA da pasta do Git. Ex.: dirname(__DIR__) . "/logs".
const DIR_LOGS = __DIR__ . "/logs";

const TIMEZONE = "America/Sao_Paulo";

// true só em desenvolvimento: mostra os erros do PHP na tela.
const EXIBIR_ERROS = false;

const DB_DATABASE = "luciloja";
const DB_HOST = "localhost";
const DB_PORT = "3306";
const DB_USER = "";
const DB_PASSWORD = "";

// Endereço público do site, sem barra no final. Usado nos links dos e-mails (nunca use o Host da requisição).
const URL_SITE = "https://www.seudominio.com.br";

// Remetente dos e-mails enviados pela aplicação (função mail() do PHP).
const EMAIL_REMETENTE = "nao-responda@seudominio.com.br";
const NOME_REMETENTE = "Veste";

// IPs de proxies/balanceadores na frente do servidor. Só deles o X-Forwarded-For/Proto é aceito.
const PROXIES_CONFIAVEIS = [];
