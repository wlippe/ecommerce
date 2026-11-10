<?php

/**
 * Modelo do config.php: copie para config.php e preencha com os dados do ambiente.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */

const DIR_ROOT = __DIR__;
// true no servidor de produção, false em desenvolvimento: escolhe as pastas de imagens e logs abaixo.
const PRODUCAO = false;

// Pastas a partir da raiz do site, sem barra no final. As de imagens também são o endereço público delas.
// A de produção é versionada no git; a de desenvolvimento fica fora dele.
const PASTA_UPLOADS_PRODUCAO = "/public/producao/uploads";
const PASTA_LOGS_PRODUCAO = "/public/producao/logs";
const PASTA_UPLOADS_DESENVOLVIMENTO = "/public/desenvolvimento/uploads";
const PASTA_LOGS_DESENVOLVIMENTO = "/public/desenvolvimento/logs";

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
