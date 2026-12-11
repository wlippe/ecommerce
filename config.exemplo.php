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
// Arquivos privados (fotos das devoluções), FORA de public/ e fora do git: só saem pela rota que confere o dono ou o administrador.
const PASTA_ARQUIVOS_PRODUCAO = "/arquivos/producao";
const PASTA_ARQUIVOS_DESENVOLVIMENTO = "/arquivos/desenvolvimento";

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

// E-mail por API do provedor: "brevo" + chave da API (Brevo > SMTP e API > Chaves de API). Outro valor ou chave vazia = usa mail().
// O remetente acima precisa estar validado no provedor. Nunca grave a chave no banco nem no git.
const EMAIL_API_PROVEDOR = "";
const EMAIL_API_CHAVE = "";

// IPs de proxies/balanceadores na frente do servidor. Só deles o X-Forwarded-For/Proto é aceito.
const PROXIES_CONFIAVEIS = [];

// Cotação de frete pelo Melhor Envio: token de acesso gerado no painel do Melhor Envio (Integrações > Permissões de acesso),
// com a permissão de cálculo de frete. Vazio = só a retirada na loja aparece no carrinho. Nunca grave o token no banco.
const MELHOR_ENVIO_TOKEN = "";
// true usa o ambiente de testes (sandbox.melhorenvio.com.br, token do sandbox); false, o de produção.
const MELHOR_ENVIO_SANDBOX = true;
// E-mail de contato técnico enviado no User-Agent, exigido pela API.
const MELHOR_ENVIO_EMAIL = "contato@seudominio.com.br";
// Segredo do aplicativo do Melhor Envio (Integrações > Área Dev.), que assina o webhook de rastreio das etiquetas
// (X-ME-Signature, URL <URL_SITE>/api/webhook/melhorenvio). Vazio = o webhook responde 401 e o rastreio fica só na consulta.
const MELHOR_ENVIO_WEBHOOK_SEGREDO = "";

// Chave da verificação em duas etapas do painel: cifra o segredo TOTP de cada administrador no banco (extensão sodium).
// 32 bytes em hexadecimal (64 caracteres), uma por ambiente, gerada com: php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
// Guarde uma cópia fora do servidor: trocar ou perder a chave invalida as duas etapas já ativadas (cada administrador
// precisa desativar no banco e ativar de novo). Vazia = as duas etapas não podem ser ativadas.
const CHAVE_TOTP = "";

// PIX automático e cartão pelo Mercado Pago (API de Orders): Access Token e Public Key da aplicação (Suas integrações > Credenciais).
// Vazio o Access Token = o PIX automático e o cartão não aparecem no checkout nem podem ser ativados; o cartão também exige a
// Public Key (a única que vai para o navegador, na tela do checkout). Nunca grave as credenciais no banco nem no git.
const MERCADO_PAGO_ACCESS_TOKEN = "";
const MERCADO_PAGO_PUBLIC_KEY = "";
// true com as credenciais de teste (só muda o aviso do painel: o ambiente vem das próprias credenciais).
const MERCADO_PAGO_SANDBOX = true;
// Assinatura secreta das notificações (webhook) do Mercado Pago (Suas integrações > Webhooks > Configurar notificações, evento
// "Order (Mercado Pago)", URL <URL_SITE>/api/webhook/mercadopago). Vazia = o webhook responde 401 e a confirmação fica só na
// consulta (botão do painel e tela do cliente).
const MERCADO_PAGO_WEBHOOK_SEGREDO = "";
// Cartão (Card Payment Brick): true só para testar a tela do checkout. A CSP aplicada libera HTTPS em geral e a CSP com os
// domínios do Mercado Pago vai como Content-Security-Policy-Report-Only (o console do navegador mostra o que ela bloquearia).
// false (ou ausente) aplica a CSP com os domínios do Mercado Pago de verdade.
const MERCADO_PAGO_CSP_TESTE = false;

// E56: segredo das tarefas agendadas (cron da hospedagem), enviado no cabeçalho X-Tarefa-Segredo de POST <URL_SITE>/api/tarefas/processar,
// ex.: curl -X POST -H "X-Tarefa-Segredo: ..." https://loja/api/tarefas/processar. Gere com: php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
// Vazio ou ausente = a rota responde 401 sem processar nada.
// const TAREFA_SEGREDO = "";
