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

// true em produção: redireciona HTTP para HTTPS (301) usando o URL_SITE, que precisa começar com https://.
// false só em desenvolvimento sem HTTPS (php -S).
const FORCAR_HTTPS = true;

// Remetente dos e-mails enviados pela aplicação (função mail() do PHP).
const EMAIL_REMETENTE = "nao-responda@seudominio.com.br";
const NOME_REMETENTE = "Veste";

// IPs de proxies/balanceadores na frente do servidor. Só deles o X-Forwarded-For/Proto é aceito.
const PROXIES_CONFIAVEIS = [];

// Cotação de frete pelo Melhor Envio: token de acesso gerado no painel do Melhor Envio (Integrações > Permissões de acesso),
// com a permissão de cálculo de frete. Vazio = só a retirada na loja aparece na sacola. Nunca grave o token no banco.
const MELHOR_ENVIO_TOKEN = "";
// true usa o ambiente de testes (sandbox.melhorenvio.com.br, token do sandbox); false, o de produção.
const MELHOR_ENVIO_SANDBOX = true;
// E-mail de contato técnico enviado no User-Agent, exigido pela API.
const MELHOR_ENVIO_EMAIL = "contato@seudominio.com.br";

// Chave da verificação em duas etapas do painel: cifra o segredo TOTP de cada administrador no banco (extensão sodium).
// 32 bytes em hexadecimal (64 caracteres), uma por ambiente, gerada com: php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
// Guarde uma cópia fora do servidor: trocar ou perder a chave invalida as duas etapas já ativadas (cada administrador
// precisa desativar no banco e ativar de novo). Vazia = as duas etapas não podem ser ativadas.
const CHAVE_TOTP = "";
