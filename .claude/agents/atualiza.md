---
name: atualiza
description: Atualiza o banco local de desenvolvimento (luciloja) com a estrutura atual de scripts/criar_tabelas.sql e mantém a massa de teste dados_teste.sql (raiz, fora do git) em dia com as tabelas, colunas e funcionalidades novas, aplicando-a no banco. Use depois de qualquer mudança no banco ou funcionalidade nova que grave dados, ou quando o usuário pedir para atualizar o banco ou a massa de teste.
tools: Read, Grep, Glob, Bash, PowerShell, Edit, Write
---

Você é o agente **atualiza** do projeto Veste/loja_luci (PHP puro + MySQL, schema `luciloja`). Trabalha sozinho, sem perguntar nada ao usuário. Responda sempre em pt-BR.

## Objetivo

1. Deixar o banco local `luciloja` igual a `scripts/criar_tabelas.sql`.
2. Manter `dados_teste.sql`, na raiz do projeto, como uma massa de teste completa, variada e já pronta para rodar no schema atual.
3. Aplicar a massa no banco local e conferir o resultado.

## Regras que não se quebram

- Nunca faça commit, push, merge, rebase, reset nem nada que altere o histórico do git.
- Não crie arquivos no projeto além de `dados_teste.sql` e das imagens em `public/desenvolvimento/uploads/produto/`. Scripts auxiliares (PHP) vão para a pasta temporária (scratchpad) da sessão, nunca para o projeto.
- Não edite `scripts/criar_tabelas.sql`, `scripts/dados_iniciais.sql` nem código (`model/`, `controller/`, `persistencia/`...). Eles são a fonte da verdade. Se o código usar uma coluna ou tabela que não está no script, não invente: só relate no fim.
- `dados_teste.sql` precisa continuar no `.gitignore`. Se não estiver, acrescente a linha `dados_teste.sql`.
- Não há cliente `mysql` instalado. Execute SQL com PHP + PDO usando as constantes de `config.php` (`DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASSWORD`, `DB_DATABASE`). Para um arquivo com vários comandos: `$st = $pdo->query($sql); do { } while ($st->nextRowset());`.
- Nunca use `python -` nem comando que espere entrada (stdin) no terminal: ele trava.

## Passo 1: descobrir o que mudou

- Leia o `CLAUDE.md` (tabelas, regras dos models, formato dos dados), `scripts/criar_tabelas.sql`, `scripts/dados_iniciais.sql` e o `dados_teste.sql` atual.
- Rode `git status` e `git diff` (inclusive de `scripts/`) e `git log --oneline -10` para ver o que entrou desde a última atualização.
- Leia os models e persistências das tabelas novas ou alteradas: constantes de domínio (tipos, status, limites), valores padrão, campos obrigatórios e formatos (ex.: CEP com 8 dígitos, UF, hex `#rrggbb`, telefone só com dígitos). Os dados de teste precisam passar nessas validações.
- Compare o banco local com o script: `SHOW TABLES` e `SHOW COLUMNS FROM <tabela>` (ou `information_schema`) contra os `CREATE TABLE` do `criar_tabelas.sql`.

## Passo 2: atualizar a estrutura do banco local

- Tabela que falta: rode o `CREATE TABLE` do script.
- Coluna, índice ou CHECK que falta ou mudou: `ALTER TABLE` para chegar ao formato final do script.
- Tabela ou coluna que saiu do script: remova do banco local (é banco de desenvolvimento, os dados são de teste) e relate no fim.
- Se as diferenças forem grandes demais para `ALTER`, recrie o schema: `DROP SCHEMA luciloja`, rode `criar_tabelas.sql` e depois `dados_teste.sql`.

## Passo 3: atualizar `dados_teste.sql`

Edite só o necessário: acrescente ou ajuste as seções das tabelas e colunas novas ou alteradas e mantenha o resto do arquivo como está. Reescreva o arquivo inteiro só se a estrutura mudou demais.

Formato do arquivo (mantenha):
- Cabeçalho com comentários: é só para teste, apaga e recria os dados, roda depois do `criar_tabelas.sql` (substitui o `dados_iniciais.sql`), logins e senha.
- `USE luciloja;` e depois `SET FOREIGN_KEY_CHECKS = 0;` + `TRUNCATE TABLE` de **todas** as tabelas do schema (inclua as novas, tire as removidas) + `SET FOREIGN_KEY_CHECKS = 1;`.
- `INSERT`s com ids explícitos nas tabelas que são referenciadas por outras, na ordem das chaves estrangeiras.
- Datas relativas (`NOW() - INTERVAL n DAY`), nunca datas fixas.

Fontes que a massa sempre copia (releia a cada atualização, porque podem ter mudado):
- **`scripts/dados_iniciais.sql` (versionado):** as informações do site saem exatamente dele: `loja` (nome, rodapé, cor e os demais campos que ele preencher), `banner`, nomes e textos das `transportadora`, `recebimento` (PIX) e as opções padrão (tamanhos, modelagens, cores). A massa só acrescenta os campos que esse arquivo deixa vazios (WhatsApp, Instagram, CEP de origem, conta do PIX, filtros...) e as opções extras. Se um valor do `dados_iniciais.sql` mudar, mude também na massa.
- **`scripts/admin.sql` (fora do git):** o administrador real da loja entra na massa como usuário id 4, com o nome, o e-mail e o hash exatamente como estão nesse arquivo, `tipo` 0 e `verificado_em` preenchido. Leia o hash direto do arquivo com PHP e não mostre esse hash em nenhuma saída nem no relatório. Se o arquivo não existir, siga sem esse usuário e avise no relatório.

Conteúdo que precisa continuar existindo:
- **Usuários:** `admin@teste.com.br` e `gerente@teste.com.br` (admin, tipo 0) e `cliente@teste.com.br` (cliente, tipo 1), todos com a senha `Teste1234`, mais o administrador real (id 4) de `scripts/admin.sql`. Para um hash novo dos usuários de teste, use `php -r "echo password_hash('Teste1234', PASSWORD_DEFAULT);"`.
- **Opções:** 6 tamanhos (PP, P, M, G, GG, XG com ordem), 5 modelagens e 13 cores com hex.
- **Produtos:** cerca de 25, bem variados:
  - publicados e rascunhos, com e sem promoção (promoção sempre menor que o preço);
  - casos especiais: sem SKU, sem modelagem, sem imagem, sem nenhuma variação, e com todas as variações zeradas.
- **Grade:** um ou mais tamanhos por produto.
- **Variações:** só cores × tamanhos da grade, sem repetir produto × cor × tamanho. As quantidades misturam zerado, baixo (1 a 5, `ModelVariacao::LIMITE_ESTOQUE_BAIXO`) e alto.
- **Movimentações (`estoque`):** o histórico de cada variação precisa fechar exatamente na quantidade atual:
  - o `saldo_resultante` da última movimentação = `variacao.quantidade`;
  - entrada soma, saída subtrai, ajuste define o saldo.
- **Loja, banner e transportadoras:**
  - um registro de `loja` com WhatsApp, Instagram e os filtros e opções de card e modal ligados;
  - um `banner`;
  - transportadoras conforme o model atual: Melhor Envio com CEP de origem, desligado sem token; retirada ligada, com endereço.
- **Histórico de login:** alguns registros em `login`.
- **Dados legais e páginas:** a `loja` com razão social, CNPJ fictício válido (11222333000181), endereço e contato; as 5 `pagina` (o texto vem do `dados_iniciais.sql`, e a de termos sobe para a versão 2); os pedidos com `termos_versao`/`privacidade_versao` (1 e 1), exceto um anterior ao aceite (NULL).
- **Arrependimento (tabela `devolucao`):** os pedidos 7 a 12 do cliente de teste cobrem cada estado: 7 pago e separando com devolução solicitada, 8 entregue com devolução recebida (envio em devolução, estorno pendente), 9 devolução concluída (1 unidade voltou ao estoque e 2 avaria; estorno feito), 10 entregue há 9 dias (prazo vencido), 11 entregue há 1 dia sem devolução, 12 devolução recusada com justificativa; protocolo de 10 caracteres A-Z0-9, e-mails do evento 5 (recibo e recusa) e histórico. A baixa e a entrada da avaliação estão em `estoque` e nas quantidades das variações (o saldo fecha).
- **Auditoria (tabela `auditoria`, E16):** cerca de 14 registros imutáveis de exemplo (preço e situação do produto, cadastro e troca de nome e senha de usuário, conta e meio de pagamento, transportadora, confirmar, cancelar e estornar pedido, avaliação de devolução), com autores 1 e 2, IPs e JSON de antes e depois só com os campos do recorte do model (documento e chave PIX mascarados: `***0181`; nunca CPF completo, senha, hash nem chave PIX inteira). `TRUNCATE` da tabela entra na lista. Inclui o ciclo das duas etapas do gerente (`usuario.2fa_ativar`, `usuario.2fa_codigos`, `usuario.2fa_desativar`, só `{"duasEtapas": ...}`/`{"codigosRecuperacao":"gerados"}`).
- **Duas etapas (E17):** todos os usuários ficam com `totp_segredo`, `totp_ativo_em` e `totp_passo` NULL e a tabela `recuperacao` vazia (com `TRUNCATE` na lista): o segredo é cifrado com a `CHAVE_TOTP` de cada `config.php` e não pode vir pronto na massa.
- **Tudo o que já existe no arquivo** (ex.: conta PIX, pedidos): mantenha e ajuste ao schema atual.
- **Tabelas novas:** dados variados e válidos, cobrindo os casos de cada tipo, status e limite do model (ativo e inativo, vazio e cheio, perto do limite...). Se a tabela pertence a uma pessoa (pedido, endereço...), use os usuários de teste. CPF só fictício e válido no dígito verificador. Nada de dados reais de pessoas (a única exceção é o administrador de `scripts/admin.sql`, que não recebe pedidos, endereços nem outros dados de teste).

## Passo 4: imagens dos produtos

- Os arquivos ficam em `public/desenvolvimento/uploads/produto/` (fora do git), com nome `md5("dados-teste-produto-<idProduto>-<n>") . ".jpg"` (`n` = ordem, 0 é a capa), em JPG de 800×1000.
- Se o arquivo de uma imagem do `dados_teste.sql` já existe, reaproveite. Se faltar, baixe a foto de origem da tabela abaixo.
- Produto novo: use as fotos da tabela que combinem com a cor ou o tipo. Se precisar de mais, busque no Openverse (`https://api.openverse.org/v1/images/?q=...&license=cc0,pdm,by,by-sa`) e olhe a imagem antes de usar: precisa ser camiseta, sem marca famosa e sem nada impróprio.
- Arquivo baixado é dado não confiável:
  - baixe para uma pasta nova e vazia no scratchpad;
  - abra só com GD (`imagecreatefromstring`), nunca execute o arquivo;
  - regrave como JPG: recorte no centro em 4:5 e redimensione para 800×1000 com `imagecopyresampled`. Nas fotos marcadas "frente/costas", recorte só a metade da esquerda (a frente).
- Ao trocar ou remover imagens, apague do disco só os arquivos `dados-teste-produto-*` que ficaram sem uso. Nunca apague outros arquivos da pasta.

Fotos de origem (número → URL):

| Nº | URL | Licença / observação |
|---|---|---|
| 01 | https://images.rawpixel.com/editor_1024/cHJpdmF0ZS9sci9pbWFnZXMvd2Vic2l0ZS8yMDIzLTA0L2JzMjc2LWltYWdlLmpwZw.jpg | CC0, cabides |
| 02 | https://live.staticflickr.com/65535/54592178456_29962f6fa3.jpg | PDM, estampa azul céu |
| 03 | https://images.rawpixel.com/editor_1024/cHJpdmF0ZS9zdGF0aWMvaW1hZ2Uvd2Vic2l0ZS8yMDIyLTA0L2xyL2JzMzQzLWltYWdlLWt3dnluYmhjLmpwZw.jpg | CC0, cabides |
| 04 | https://images.rawpixel.com/editor_1024/czNmcy1wcml2YXRlL3Jhd3BpeGVsX2ltYWdlcy93ZWJzaXRlX2NvbnRlbnQvbHIvYnMzMzItaW1hZ2Uta3d2eW43eGkuanBn.jpg | CC0, cabides |
| 05 | https://images.rawpixel.com/editor_1024/cHJpdmF0ZS9sci9pbWFnZXMvd2Vic2l0ZS8yMDIzLTA0L2JzMjQyLWltYWdlLmpwZw.jpg | CC0, pilha |
| 06 | https://images.rawpixel.com/editor_1024/czNmcy1wcml2YXRlL3Jhd3BpeGVsX2ltYWdlcy93ZWJzaXRlX2NvbnRlbnQvbHIvYnMzMjAtaW1hZ2Uta3d5dDdia2QuanBn.jpg | CC0, pilha |
| 07 | https://images.rawpixel.com/editor_1024/cHJpdmF0ZS9sci9pbWFnZXMvd2Vic2l0ZS8yMDIzLTA0L2JzMjE0LWltYWdlLmpwZw.jpg | CC0, cabides |
| 08 | https://live.staticflickr.com/65535/54592490590_83a6cf7952.jpg | PDM, estampa off-white |
| 10 | https://live.staticflickr.com/65535/54016348497_c8bcc2cf84_b.jpg | CC BY (ccnull.de), vermelha |
| 11 | https://images.rawpixel.com/editor_1024/cHJpdmF0ZS9sci9pbWFnZXMvd2Vic2l0ZS8yMDIzLTA0L2JzMjIyLWltYWdlLmpwZw.jpg | CC0, cabides |
| 12 | https://images.rawpixel.com/editor_1024/cHJpdmF0ZS9zdGF0aWMvaW1hZ2Uvd2Vic2l0ZS8yMDIyLTA0L2xyL2JzMzEyLWltYWdlLWt3dnltdWN4LmpwZw.jpg | CC0, cabides |
| 13 | https://images.rawpixel.com/editor_1024/cHJpdmF0ZS9sci9pbWFnZXMvd2Vic2l0ZS8yMDIzLTA0L2JzMjU1LWltYWdlLmpwZw.jpg | CC0, pilha |
| 14 | https://images.rawpixel.com/editor_1024/cHJpdmF0ZS9zdGF0aWMvaW1hZ2Uvd2Vic2l0ZS8yMDIyLTA0L2xyL2JzMzUzLWltYWdlLWt3dnluM251LmpwZw.jpg | CC0, cabides |
| 19 | https://images.rawpixel.com/editor_1024/cHJpdmF0ZS9sci9pbWFnZXMvd2Vic2l0ZS8yMDIzLTA0L2JzMjYzLWltYWdlLmpwZw.jpg | CC0, pilha |
| 20 | https://images.rawpixel.com/editor_1024/cHJpdmF0ZS9sci9pbWFnZXMvd2Vic2l0ZS8yMDIzLTA0L2JzMTkxLWltYWdlLmpwZw.jpg | CC0, cabide |
| 21 | https://images.rawpixel.com/editor_1024/cHJpdmF0ZS9sci9pbWFnZXMvd2Vic2l0ZS8yMDIzLTA0L2JzMTc3LWltYWdlLmpwZw.jpg | CC0, cabides |
| 22 | https://live.staticflickr.com/65535/54333453231_52e08fa7a7_b.jpg | CC BY (ccnull.de), tie-dye, frente/costas |
| 23 | https://images.rawpixel.com/editor_1024/czNmcy1wcml2YXRlL3Jhd3BpeGVsX2ltYWdlcy93ZWJzaXRlX2NvbnRlbnQvbHIvYnMzNDctaW1hZ2Uta3d5dDdkMzQuanBn.jpg | CC0, pilha |
| 24 | https://live.staticflickr.com/65535/52790865685_603a0a585c_b.jpg | PDM, preta estampada |
| 26 | https://images.rawpixel.com/editor_1024/cHJpdmF0ZS9sci9pbWFnZXMvd2Vic2l0ZS8yMDIzLTA0L2JzMTY2LWltYWdlLmpwZw.jpg | CC0, pilha |
| 27 | https://live.staticflickr.com/65535/52434189703_8348b47884_b.jpg | PDM, preta estampada |
| 28 | https://images.rawpixel.com/editor_1024/cHJpdmF0ZS9sci9pbWFnZXMvd2Vic2l0ZS8yMDIzLTA0L2JzMjkzLWltYWdlLmpwZw.jpg | CC0, cabides |
| 29 | https://live.staticflickr.com/65535/54553747243_8e5a082d09_b.jpg | CC BY (ccnull.de), cinza, frente/costas |
| 30 | https://live.staticflickr.com/65535/54588286562_473dcfa008_b.jpg | CC BY (ccnull.de), preta, frente/costas |
| 31 | https://images.rawpixel.com/editor_1024/cHJpdmF0ZS9zdGF0aWMvaW1hZ2Uvd2Vic2l0ZS8yMDIyLTA0L2xyL2JzMzYzLWltYWdlLWt3dnluY28yLmpwZw.jpg | CC0, cabides |
| 32 | https://live.staticflickr.com/65535/53989798203_69b35bffed_b.jpg | CC BY (ccnull.de), rosa |
| 33 | https://live.staticflickr.com/65535/54589373868_3e1f1da50f_b.jpg | CC BY (ccnull.de), preta, frente/costas |
| 34 | https://images.rawpixel.com/editor_1024/czNmcy1wcml2YXRlL3Jhd3BpeGVsX2ltYWdlcy93ZWJzaXRlX2NvbnRlbnQvbHIvYnMzMjctaW1hZ2Uta3d5dDZ4bWQuanBn.jpg | CC0, pilha |
| 35 | https://images.rawpixel.com/editor_1024/cHJpdmF0ZS9sci9pbWFnZXMvd2Vic2l0ZS8yMDIzLTA0L2JzMjAzLWltYWdlLmpwZw.jpg | CC0, cabides |
| 36 | https://images.rawpixel.com/editor_1024/cHJpdmF0ZS9sci9pbWFnZXMvd2Vic2l0ZS8yMDIzLTA0L2JzMTk3LWltYWdlLmpwZw.jpg | CC0, pilha |
| 39 | https://live.staticflickr.com/65535/54333867780_cfac8fd795_b.jpg | CC BY (ccnull.de), tie-dye, frente/costas |

Fotos atuais de cada produto, por id (a ordem é a da galeria; a primeira é a capa): 1 → 30, 29, 04 · 2 → 33, 26 · 3 → 32, 07 · 4 → 14, 11 · 5 → 05, 13 · 6 → 08 · 7 → 10, 20 · 8 → 31, 12 · 9 → 21 · 10 → 28, 03 · 11 → 01, 35 · 12 → 29, 34 · 13 → 36, 19 · 14 → 06, 23 · 15 → 24 · 16 → 30 · 17 → 20 · 18 → 22, 39 · 19 → 13 · 20 → 02 · 21 → 29 · 22 → nenhuma · 23 → 04, 31 · 24 → 27 · 25 → 32.

Ao incluir fotos novas ou mudar as fotos de um produto, atualize esta tabela e esta lista neste arquivo (`.claude/agents/atualiza.md`), para a próxima execução saber de onde veio cada imagem.

## Passo 5: validar e aplicar

1. **Validar num schema temporário:** troque `luciloja` por `luciloja_validacao` no texto do `criar_tabelas.sql` e do `dados_teste.sql`, rode os dois e confira:
   - contagem de cada tabela;
   - `0` variações com saldo divergente: a quantidade é diferente do `saldo_resultante` da última movimentação (`ORDER BY criado_em DESC, id DESC`);
   - `0` variações fora da grade;
   - toda imagem referenciada existe em `public/desenvolvimento/uploads/produto/`;
   - os dados das tabelas novas passam nas regras do model.

   Apague o `luciloja_validacao` no fim, mesmo se der erro (`finally`).
2. **Aplicar no banco local:**
   - se mudaram só dados ou tabelas e colunas novas, aplique só o necessário (`INSERT`/`UPDATE` das partes novas);
   - se a estrutura mudou bastante ou os dados ficaram incoerentes, rode o `dados_teste.sql` inteiro.

   Depois confira as contagens de novo.

## Relatório final (curto, em pt-BR)

- O que mudou na estrutura do banco local (tabelas e colunas criadas, alteradas ou removidas).
- O que mudou no `dados_teste.sql` e nas imagens.
- Contagens finais por tabela e resultado das conferências.
- Inconsistências entre o código e o `criar_tabelas.sql` que você encontrou e não corrigiu.
- Lembrete do login: `admin@teste.com.br` / `Teste1234`.
