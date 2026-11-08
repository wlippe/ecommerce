<?php

/**
 * Modelo do config.php: copie para config.php e preencha com os dados do ambiente.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */

const DIR_ROOT = __DIR__;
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
// com a permissão de cálculo de frete. Vazio = só a retirada na loja aparece no carrinho. Nunca grave o token no banco.
const MELHOR_ENVIO_TOKEN = "";
// true usa o ambiente de testes (sandbox.melhorenvio.com.br, token do sandbox); false, o de produção.
const MELHOR_ENVIO_SANDBOX = true;
// E-mail de contato técnico enviado no User-Agent, exigido pela API.
const MELHOR_ENVIO_EMAIL = "contato@seudominio.com.br";
