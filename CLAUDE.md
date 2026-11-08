# Veste — E-commerce de camisetas (loja_luci)

Catálogo público de camisetas (modelagens, cores, tamanhos, estoque) + painel administrativo. Autor: Walter Felipe Bachmann.

## Stack

- Back-end: PHP puro, sem frameworks e sem Composer. MVC + camada de persistência própria. PDO + MySQL.
- Front-end: AngularJS 1.8.3 (componentes `.component`), Bootstrap 5.3.3 + Bootstrap Icons 1.11.3, servidos do próprio site em `public/lib/` (sem CDN; o único recurso externo é o Google Fonts das fontes da web da loja).
- Servidor: Apache com `.htaccess`. Só arquivos existentes em `public/` e de tipos estáticos (`Ambiente::EXTENSOES_PUBLICAS`: css, js, html, imagens, fontes) são servidos direto; todo o resto (PHP, `scripts/`, `logs/`, `view/`, `CLAUDE.md`...) é reescrito para `index.php`. Também desliga listagem de diretórios. Os cabeçalhos de segurança (`nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy`, `Content-Security-Policy` (scripts só do próprio site, sem inline e sem eval; externo só o Google Fonts; as views usam `ng-csp="no-unsafe-eval"` e `<head ng-non-bindable>`, para dados da loja escritos no HTML não virarem expressão do Angular) e HSTS em HTTPS) saem do `Ambiente::configurar()` em toda resposta do PHP, também no `php -S`; o `.htaccess` repete os mesmos valores só para os estáticos de `public/` (`<FilesMatch>` com `mod_headers`): ao mudar um valor, mude nos dois. No `php -S` os estáticos saem sem esses cabeçalhos. Com `FORCAR_HTTPS`, o `index.php` redireciona HTTP para HTTPS (301, base `URL_SITE`). Bibliotecas em `public/lib/`, um arquivo minificado por item (`angular.min.js`, `bootstrap.min.css`, `bootstrap.bundle.min.js`, `bootstrap-icons.min.css` com a fonte woff2 embutida em base64, sem `sourceMappingURL`): ao trocar a versão, substitua o arquivo inteiro do mesmo jeito. O site precisa ficar na raiz do domínio (`/public/...` é caminho absoluto). Em desenvolvimento, rode `php -S localhost:8080 index.php`: o `index.php` serve só os arquivos de `public/` e manda o resto para as rotas, como o `.htaccess` (sem o `index.php` no comando, o servidor expõe todos os arquivos). Limite de upload: o `.htaccess` define `upload_max_filesize`/`post_max_size` só com mod_php; com PHP-FPM, configure no `php.ini`.
- Banco: schema `luciloja`. Scripts em `scripts/`: `criar_tabelas.sql` (schema e tabelas) e depois `dados_iniciais.sql` (tamanhos, modelagens, cores e o administrador inicial). Mudanças no banco: ver "Alterações no banco".
- Configuração: `config.php` (`DIR_ROOT`, `TIMEZONE`, `EXIBIR_ERROS`, `DB_*`, `URL_SITE` para os links dos e-mails, `FORCAR_HTTPS` (`true` em produção; ausente vale `false`), `EMAIL_REMETENTE`/`NOME_REMETENTE`, `PROXIES_CONFIAVEIS`, `MELHOR_ENVIO_TOKEN`/`MELHOR_ENVIO_SANDBOX`/`MELHOR_ENVIO_EMAIL` para a cotação de frete; configs antigos sem elas ficam sem cotação) fica fora do git; o modelo versionado é `config.exemplo.php`. `EXIBIR_ERROS = true` só em desenvolvimento.

## Fluxo de uma requisição

`index.php` (só chama classes, cada linha com um comentário, sem função nem `__DIR__`) → `config.php` → `autoloader.php` (`Autoloader::registrar()`) → `Ambiente::isArquivoPublico()` (servidor embutido entrega o arquivo de `public/`) → `Ambiente::configurar()` (`ob_start`, fuso e cabeçalhos de segurança) → `TratamentoErro::registrar()` → `Ambiente::redirecionarHttps()` (com `FORCAR_HTTPS`) → `Sessao::retomar()` (só retoma a sessão se o navegador mandou o cookie) → `web.php` (declara as rotas e chama `process()`).

- `Autoloader` só carrega os namespaces `Controller`, `Model`, `Persistencia` e `Utils`, e só inclui arquivo que existe.
- `Utils\TratamentoErro` captura avisos, exceções e erros fatais não tratados: grava no `Log`, descarta a saída parcial (o `Ambiente::configurar()` liga `ob_start()`) e responde 500: JSON para quem espera JSON, formulário nativo do login/senha (painel e `/conta/...` da loja) volta à tela com `?erro=interno` (toast), telas recebem `view_500.php`.
- `web.php` usa `Controller\ControllerRoute`:

```php
$rotas->view("/", "view/view_catalogo.php");
$rotas->view("/admin/dashboard", "view/view_dashboard.php")->admin();
$rotas->get("/api/cores", "Controller\ControllerCor", "listar");
$rotas->post("/api/cores", "Controller\ControllerCor", "salvar")->admin();
$rotas->fallback("view/view_404.php");
$rotas->process();
```

- O `ControllerRoute` compara o caminho da URL (`HttpRequest::getCaminho()`: sem query string e sem `/` final) e o método HTTP. `view` e `get` atendem GET/HEAD; `post` atende POST. Mesmo caminho pode ter um `view`/`get` e um `post`.
- Antes de executar a rota, o roteador aplica, nesta ordem:
  - caminho existe, mas o método não → 405 para quem espera JSON; nas telas, a página não encontrada;
  - caminho não existe → 404 (JSON em `/api`, senão a tela de fallback);
  - `->admin()` sem login → tela redireciona para `/admin/login`, API responde 401; `->cliente()` sem login → tela redireciona para `/conta/entrar?voltar=<página>`, API responde 401; logado com o tipo errado (cliente em `->admin()`, administrador em `->cliente()`) → tela volta para `/`, API responde 403;
  - todo `post` exige token CSRF válido (cabeçalho `X-Token-Csrf` ou campo `token_csrf`), senão 403.
- Rotas `view` incluem o arquivo a partir de `DIR_ROOT`. Rotas `get`/`post` recebem o nome completo do controller em texto, igual à view (`"Controller\ControllerCor"`; o `web.php` não tem `use` nem `::class`), instanciam o controller, que precisa estender `ControllerPadrao`, e chamam o método público informado. Rota mal configurada vai para o log e responde 500.
- `Utils\Route` é o modelo de uma rota (tipo GET/POST/VIEW, caminho, view, controller, método, `admin()`, `cliente()`).

## Estrutura de pastas e nomenclatura

| Pasta | Conteúdo | Arquivo → Classe |
|---|---|---|
| `controller/` | Controladores, namespace `Controller` | `controller_produto.php` → `ControllerProduto` |
| `model/` | Modelos (POJO com getters/setters), namespace `Model` | `model_cor.php` → `ModelCor` |
| `persistencia/` | Acesso ao banco, namespace `Persistencia` | `persistencia_cor.php` → `PersistenciaCor` |
| `scripts/` | Scripts SQL (bloqueados na web) | `criar_tabelas.sql`, `dados_iniciais.sql` |
| `utils/` | Utilitários, namespace `Utils` | `date_utils.php` → `DateUtils` |
| `view/` | Páginas em PHP (HTML com os dados da loja no `<head>`) que montam o `<app-...>` raiz | `view_catalogo.php` |
| `public/app/` | Módulos raiz Angular, um por tela | `catalogo.app.js`, `painel.app.js` |
| `public/core/` | Base Angular de todas as telas | `core.module.js`, `csrf.service.js`, `api.service.js` |
| `public/services/` | Serviços Angular por assunto | `produto.service.js`, `estoque.service.js` |
| `public/styles/` | Base compartilhada (`base.css`) e painel (`painel.css`) | |
| `public/lib/` | Bibliotecas de terceiros minificadas, um arquivo por item, sem subpastas | `angular.min.js`, `bootstrap.min.css`, `bootstrap.bundle.min.js`, `bootstrap-icons.min.css` |
| `public/components/<nome>/` | Um componente Angular: `.html` + `.js` + `.css` | `modal-produto/modal-produto.{html,js,css}` |
| `public/uploads/produto/` | Imagens enviadas (ignorada no git) | |

Autoloader (`autoloader.php`): namespace e classe viram snake_case em minúsculas e mapeiam direto para o caminho do arquivo. `Persistencia\PersistenciaCor` → `persistencia/persistencia_cor.php`. Novo arquivo/classe precisa respeitar isso, senão não carrega.

**Nomes de uma palavra só:** tabelas, models e persistências usam sempre um nome simples, e o model e a persistência repetem o nome da tabela: `estoque` → `ModelEstoque` / `PersistenciaEstoque`, `login` → `ModelLogin` / `PersistenciaLogin`. Nada de nomes compostos como `estoque_movimentacao` ou `ModelTentativaLogin`. Se não houver uma palavra que diga claramente o que a tabela guarda, proponha opções ao usuário antes de criar.

## Back-end: como funciona

### Model
Classe com propriedades `private`, getters e setters (setters retornam `$this`). Constantes de domínio dentro do model (ex.: `ModelUsuario::TIPO_ADMIN`). Métodos de regra simples ficam no model (`isAdmin()`).

### Persistência
- `Persistencia` (interface) exige `getModelClass()`, `getTable()`, `setRelacionamento()`.
- `PersistenciaPadrao` (abstract) faz o CRUD genérico a partir do mapeamento de colunas: `getById`, `insere`, `altera`, `delete`, `getAllModels` (públicos) e `getModelsBySql`, `getModelBySql`, `getModelByColumnValue` (protected).
- Cada persistência concreta só declara o mapeamento:

```php
public function setRelacionamento() {
    $this->addColuna("id")->primaryKey()->autoIncrement();
    $this->addColuna("nome")->notNull();
}
```

`addColuna($nomeBanco, $nomeModel = null)`: o segundo parâmetro é o nome da propriedade no model quando difere da coluna (`addColuna("preco_promocional", "precoPromocional")`). Colunas preenchidas pelo banco (`criado_em`, `atualizado_em`) usam `->somenteLeitura()`: são lidas, mas ficam fora do insert/update. Chaves estrangeiras usam `->foreignKey()`. Valores padrão (status, tipo, quantidade, ordem) ficam na inicialização da propriedade do model, pois o `insere` exige valor nas colunas `notNull`. `getGetter`/`getSetter` (privados na `PersistenciaPadrao`) derivam `getXxx`/`setXxx` do nome do model.

- Consultas específicas viram métodos da própria persistência, sempre com SQL parametrizado (`:param`) via `Utils\Query` (`fetch`, `fetchAll`, `executeSql`, `executeUpdate`, `executeInsert`). Nunca concatene valores no SQL.
- `Utils\Conexao::get()` devolve o PDO da requisição (uma conexão só, utf8mb4, fetch assoc, exceptions, prepares reais, `FOUND_ROWS`). O `Query` não fecha a conexão a cada SQL, o que permite transações. Erros de conexão/SQL vão para `Utils\Log`; o `Query` devolve `false`/`null` em vez de lançar exceção. Quando `null` pode ser "não encontrado" ou "erro" (`fetch`, `getById`, `getBy...`), confira `isErro()` do `Query` ou da persistência; regra de segurança (limite de tentativas, reenvio) trata erro como bloqueio. `insere`/`altera`/`delete` também não lançam: devolvem `null`/`false` e registram no `Log`; `altera` devolve `false` quando o registro não existe. Nas listas, `null` (erro) e `[]` (vazio) são diferentes: `getModelsBySql`, `getMapaPorId`, `getAgrupadasPorProduto` e `carregarRelacionamentos` repassam o `null`, e o controller responde 500 com `responderErroInterno()`.

### Camadas
`Controller` → `Persistencia` → `Model`. Não existem camadas Service nem DTO.

- **Model:** guarda os dados e as regras simples do domínio, como `isAdmin()`, `getEstoqueTotal()` e `calcularSaldo()`. Também define o próprio formato de saída na API (`jsonSerialize`).
- **Persistência:** acesso a dados e montagem de relacionamentos (`carregarRelacionamentos`, `getAgrupadasPorProduto`, `getMapaPorId`).
- **Controller:** lê, sanitiza e valida a entrada, aplica as regras que envolvem várias tabelas (transação, upload, saldo de estoque) e responde.
- **Regra violada:** vira erro no `Validate` e resposta 422. Erro técnico vai para o `Log`, com resposta 500 e mensagem genérica.

### Controller
Todo controller da API estende `Controller\ControllerPadrao` (abstract) e tem métodos públicos sem parâmetro. Fluxo: ler já sanitizado → validar com `Utils\Validate` → montar model → persistir (com transação quando envolve várias tabelas) → responder. A senha é gravada com hash (`Criptografia::gerarHash`), nunca em texto puro; campos de senha são lidos crus com `getRequest()->getParametro()` (sem trim) e conferidos com `is_string`.

`ControllerPadrao` oferece:
- **Leitura do corpo** (JSON ou formulário), já sanitizada: `getTexto`, `getInteiro`, `getDecimal`, `getEmail`, `getBooleano`, `getListaTexto` (campo[] como lista de textos).
- **Leitura da query string:** `getQueryTexto`, `getQueryInteiro`.
- **Respostas:** `responderSucesso`, `responderCriado` (201), `responderSemConteudo` (204), `responderErro`, `responderErroInterno` (500 com mensagem genérica), `responderErroValidacao($validate)` (422 com os erros por campo), `responderNaoEncontrado`, `redirecionar($caminho)` (só caminhos internos).
- **Acesso direto:** `getRequest()` / `getResponse()`, `getIdUsuarioLogado()`.
- **Usuário logado:** `ControllerPadrao::getUsuarioLogado()` (estático) carrega o usuário da sessão do banco, uma vez por requisição, administrador ou cliente. O `ControllerRoute` usa esse método para conferir `isAdmin()` (`->admin()`) ou `isCliente()` (`->cliente()`).

Cadastros de opções (tamanho, cor, modelagem) estendem `ControllerAtributo` (abstract), que já implementa `listar`, `salvar` (cria sem id, altera com id, nome único) e `remover` (409 se em uso). O filho só informa `getPersistencia()`, `criarModel()`, `getTamanhoMaximoNome()` e `getRotulo()`, e pode sobrescrever `normalizarNome()` e `preencherModel()` para campos extras (hex da cor, ordem do tamanho).

Login e CSRF já são conferidos pelo `ControllerRoute` antes de chegar ao controller.

**Edição altera o registro existente** (regra fixa: aplique sempre, sem esperar pedido): a ação do lápis (editar) DEVE alterar o registro aberto, identificado pelo id que a tela envia, e JAMAIS criar outro registro no banco. Toda informação do registro pode ser corrigida na edição (inclusive o que identifica a linha, como cor e tamanho da variação). Se a correção bater com outro registro que já existe, responda 422 em vez de criar ou juntar. Edição sem id ou com id inexistente responde erro (422/404), nunca vira cadastro. Listas filhas editadas junto (grade, galeria) são sincronizadas: o que continua fica com o mesmo id, só o incluído é inserido e só o retirado é apagado; nada de apagar tudo e regravar. Criar registro novo é só do botão Adicionar/cadastro (e da movimentação sem id, que cria a variação).

```php
class ControllerCor extends ControllerPadrao {

    public function salvar() {
        $nome = $this->getTexto("nome");
        $validate = new Validate();
        $validate->required("nome", $nome)->max("nome", $nome, 50);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }
        // monta o model, persiste e responde com responderCriado(...)
    }

}
```

### Onde está cada regra

| Controller | Regras |
|---|---|
| `ControllerLogin` | só admin entra (`autenticar`); a conferência fica em `entrar($tipo)` (protected, devolve `LOGIN_OK`/`LOGIN_INCORRETO`/`LOGIN_BLOQUEADO`/`LOGIN_ERRO_INTERNO`), reaproveitada pelo `ControllerCliente`; usuário de outro tipo recebe o mesmo "login incorreto" da senha errada (cliente no `/admin/login`, admin no `/conta/entrar`) e a tentativa conta como falha; erro no banco ao buscar o e-mail = `?erro=interno`; e-mail inexistente gasta o mesmo tempo com `Criptografia::simularVerificacao` (bcrypt no custo atual); hash antigo é refeito após o login; a tentativa é gravada como falha antes de conferir a senha (`registrarTentativa`, no `ControllerPadrao`) e vira sucesso no fim (`confirmarTentativa`), para requisições em paralelo não furarem o limite; 5 falhas do mesmo e-mail no mesmo IP em 15 minutos (contadas desde o último sucesso daquele e-mail naquele IP) ou 20 falhas do IP em 15 minutos (em qualquer e-mail, sem zerar por sucesso: login numa conta própria não libera testes contra outras) bloqueiam (`?erro=bloqueado`); erro no banco bloqueia; todo login (sucesso, falha ou bloqueado) fica registrado na tabela `login` (tipo 1); "Manter conectado" (`conectado=1`) grava um token de 30 dias no cookie `LUCICONECTADO`, trocado a cada restauração da sessão (o antigo vale mais 1 minuto, por causa das requisições em paralelo); `sair` apaga esse token |
| `ControllerSenha` | painel (`recuperar`/`redefinir`, telas `/admin/...`) e loja (`recuperarConta`/`redefinirConta`, telas `/conta/...`) com as mesmas regras; só os redirecionamentos mudam pela tela usada, e o link do e-mail vai pelo tipo do usuário (admin → `/admin/redefinir-senha`, cliente → `/conta/redefinir-senha`). Recuperação (sempre responde igual, exista ou não o e-mail e mesmo bloqueado; cada pedido com e-mail válido entra na tabela `login` (tipo 3, e-mail e IP; o e-mail não vai para o `Log`); acima de 10 pedidos do IP na última hora, ou com erro no banco, só não envia; um link válido por vez, no máximo um envio a cada 5 minutos por usuário, válido por 60 minutos, enviado por `Mail`), redefinição (token válido + `Validate::password` + confirmação; troca o hash e apaga todos os tokens do usuário) |
| `ControllerCliente` (estende `ControllerLogin`) | conta do cliente na loja, formulários nativos: `cadastrar` (nome até 100, e-mail normalizado até 150, `Validate::password` + confirmação; limite de cadastro da E30 (`TIPO_CADASTRO`, 5 por IP por hora); sempre tipo cliente, `tipo` do POST é ignorado; o hash é gerado mesmo com e-mail existente (mesmo tempo); e-mail já cadastrado (inclusive na corrida do 1062) recebe a mesma resposta e o dono ganha um e-mail avisando, com os links de entrar e recuperar da área dele; o novo cliente recebe o link de confirmação; ninguém sai logado do cadastro, para a tela não revelar se o e-mail existe: volta para `/conta/entrar?cadastro=1`; o carrinho continua pelo cookie próprio; os e-mails saem depois do `Ambiente::encerrarResposta()`), `autenticar` (`entrar(TIPO_CLIENTE)`, mesmos limites, tabela `login` tipo 1, "Manter conectado" e rehash do admin; volta para o `voltar` do formulário se for caminho interno da loja (`getVoltar`: começa com uma `/`, sem `\`, controle ou segmento com ponto, nunca `/admin`, `/api` ou as telas de acesso), senão `/`), `sair` (encerra a sessão e o "Manter conectado", volta para `/`), `verificar` (POST do botão da tela aberta pelo link, para leitores de link do e-mail não confirmarem sozinhos; não exige login; token `TIPO_VERIFICACAO` válido grava `verificado_em` (`PersistenciaUsuario::marcarVerificado`) e apaga os links de confirmação do usuário; inválido/expirado → `?erro=link`), `reenviarVerificacao` (cliente logado; 422 se já confirmado; um envio a cada 5 minutos (429); um link válido por vez, 24 h), `atual` (o cliente logado, com `verificado`). Falha do `mail()` só vai para o `Log` |
| `ControllerProduto` | `cadastrar` (produto + grade de tamanhos + imagens numa transação, sem estoque; se falhar, desfaz o banco e apaga os arquivos gravados), `alterar` (dados e galeria numa transação: a tela envia todos os campos, pois a linha inteira é regravada; a grade é sincronizada: mantém as linhas que continuam, grava só os tamanhos novos e apaga os desmarcados; `ordem_imagens[]` só aceita arquivos do próprio produto, sem repetir, até 10; as imagens que saíram têm o arquivo apagado só depois do commit), `remover` (o banco apaga em cascata; os arquivos são apagados aqui), `listar` |
| `ControllerEstoque` | `listar` (por produto, cor e ordem do tamanho), `movimentar` (só tamanhos da grade do produto; trava a variação com `FOR UPDATE`; saldo por `ModelEstoque::calcularSaldo`; saída não deixa negativo; saída e ajuste não deixam o físico abaixo do reservado ativo (422 dizendo quanto está reservado e quanto está livre); entrada e ajuste criam a variação se não existir; com `id_variacao` (lápis da tabela) corrige produto, cor e tamanho da própria variação, recusando combinação que já exista em outra linha; grava o histórico com o saldo resultante), `remover` (exclui a variação; o banco apaga o histórico em cascata) |
| `ControllerDashboard` | `resumo` (`ModelResumo`), `alertas` (todas as variações sem estoque ou com estoque baixo, da menor quantidade para a maior; o front mostra as primeiras e usa o tamanho da lista como total), `recentes` |
| `ControllerHome` | catálogo: só produtos publicados; o estoque por cor/tamanho do JSON é o disponível (físico menos reservas ativas) |
| `ControllerCarrinho` | carrinho do visitante, sem login: cookie `LUCICARRINHO` (httponly, 30 dias, renovado a cada escrita) com token de `ModelCarrinho::gerarToken`, formato conferido (`isTokenValido`; inválido = carrinho vazio); o banco guarda só o hash (`chave`); o cookie só nasce na primeira inclusão (listar sem cookie não cria cookie nem sessão); só variação existente de produto publicado; quantidade ≥ 1 e a linha nunca passa do disponível da variação (físico menos reservas ativas; 422 em `quantidade`); até `LIMITE_ITENS` (30) variações por carrinho; `adicionar` soma num `UPDATE` condicional (`somarQuantidade`) e, se outra requisição incluiu o mesmo item junto (chave única), soma a ele; preço sempre do produto (`getPrecoEfetivoCentavos`), nunca da tela; toda resposta é a lista atualizada |
| `ControllerFrete` | `cotar` (público + CSRF, sem login): `cep` com 8 dígitos (aceita hífen; inválido = 422 antes de qualquer chamada externa); os itens vêm do cookie do carrinho no servidor (nunca da tela), só os disponíveis (nenhum = 422); cota em cada transportadora ativa do tipo Melhor Envio com CEP de origem (`Utils\MelhorEnvio`, fora de qualquer transação), ordena do mais barato ao mais caro e põe a retirada ativa no fim (grátis, prazo = dias de separação); a manual é ignorada; API fora/sem token = só a retirada com o aviso em `meta` (texto), ou 503 "Cálculo de frete indisponível no momento." se não sobrar opção ou nada estiver ativo; os valores são só da tela, o pedido cota de novo. A cotação fica no `cotarEntregas($cep, $itens)` (protected; sem CEP, só a retirada, sem chamar a API), com `getChaveCarrinho()` e `carregarCarrinho($chave)`, reaproveitados pelo `ControllerPedido` (que estende o `ControllerFrete`) |
| `ControllerPedido` (estende `ControllerFrete`) | `criar` (cliente logado; e-mail não confirmado → 403 "Confirme seu e-mail para finalizar a compra."): valida tudo (422 por campo: `chave` UUID, `frete`, nome até 100, e-mail até 150, telefone com DDD 10–11 dígitos, CPF com dígitos verificadores (`Validate::cpf`) e, fora da retirada (`ModelCotacao::isCodigoRetirada`), CEP 8 dígitos, logradouro, número, complemento opcional, bairro, cidade e UF da lista; na retirada o endereço nem é lido e fica NULL); **idempotência**: pedido do cliente com a mesma `chave` é devolvido (200) sem criar nada, conferido antes e de novo dentro da transação (depois da trava) e, na corrida da UNIQUE (1062), busca e devolve o existente; carrinho do cookie no servidor (vazio → 422 `carrinho`; item indisponível → 422 `item-<idVariacao>` com nome, cor, tamanho e quanto há); o frete é cotado de novo **antes** da transação (`cotarEntregas`) e achado pelo `codigo` (não achou ou API fora → 422 "Calcule o frete novamente."; o valor da tela nunca é usado); **transação**: trava as variações com `PersistenciaVariacao::bloquear` (`FOR UPDATE`, id crescente) antes de qualquer leitura, relê produto, preço e reservado, confere o disponível de cada item, insere pedido (totais em centavos por `ModelPedido::calcularTotais`), itens (fotografia) e reservas (2 h) e tira só esses itens do carrinho; deadlock (1213/40001, `Conexao::isDeadlock`) repete a transação uma vez; outro erro → desfaz → 500 genérico; 201 com o `ModelPedido` relido. `listar` (`GET /api/pedidos`): os pedidos do cliente logado com os itens. O CPF nunca vai para o `Log` nem para mensagens; no JSON sai mascarado |
| `ControllerTransportadora` | `listar` (todas), `salvar` (sem id cadastra só Melhor Envio ou manual; com id altera o próprio registro; nome até 60, `prazo_extra` 0 a 30, `ativo`; Melhor Envio/manual: `cep` 8 dígitos (obrigatório para ativar o Melhor Envio) e `servicos` (ids separados por vírgula, normalizados sem repetir; vazio = todos); a manual não pode ser ativada (ainda não cota); retirada: o tipo não muda e `descricao` é obrigatória para ativar), `remover` (204; a retirada responde 422: só se desativa) |
| `ControllerUsuario` | `alterarNome` e `alterarSenha` mexem só no usuário logado; trocar a senha exige a senha atual (com o mesmo limite de falhas do login, registrado na tabela `login`) + `Validate::password` + confirmação, apaga todos os tokens do usuário (desconecta os outros navegadores), atualiza a assinatura da sessão atual (`Sessao::atualizarAssinatura`) e, se este navegador usava "Manter conectado", gera um token novo |

Regras de produto: SKU único (opcional); grade de tamanhos (`tamanhos[]`, nomes) com pelo menos um tamanho, e tamanho com estoque não sai da grade; preço promocional menor que o preço normal; a modelagem chega pelo **nome** e precisa existir (opcional); status `ativo`/`rascunho`; até 10 imagens JPG/PNG/WEBP de até 5 MB (tipo conferido pelo conteúdo, nome gerado pelo servidor); `peso` (kg, > 0 e até 30; a tela digita gramas e envia kg com 3 casas), `altura`, `largura` e `comprimento` (cm inteiros de 1 a 100) do produto embalado, obrigatórios no cadastro e na alteração (usados na cotação do frete); o cadastro não recebe estoque: as quantidades entram só por movimentação (`POST /api/estoque/movimentar`), que cria a variação na primeira entrada e registra o histórico.

### API (rotas em `web.php`)

| Método e rota | Controller::método | Acesso | Entrada / saída |
|---|---|---|---|
| `GET /`, `GET /carrinho`, `GET /admin/login` | views | público | telas |
| `GET /admin/dashboard` | view | admin | tela do painel |
| `POST /admin/login` | `ControllerLogin::autenticar` | público + CSRF | form `email`, `password`, `token_csrf` → 302 para `/admin/dashboard` ou `/admin/login?erro=1` |
| `POST /admin/sair` | `ControllerLogin::sair` | CSRF | → 302 `/admin/login` (encerra a sessão e o "Manter conectado") |
| `GET /api/sessao/token` | `ControllerLogin::token` | público | token CSRF (string) |
| `GET /admin/recuperar-senha`, `GET /admin/redefinir-senha` | view (`view_login.php`) | público | o `<app-login>` escolhe o formulário pelo caminho |
| `POST /admin/recuperar-senha` | `ControllerSenha::recuperar` | público + CSRF | form `email` → 302 `/admin/recuperar-senha?enviado=1` |
| `POST /admin/redefinir-senha` | `ControllerSenha::redefinir` | público + CSRF | form `token`, `senha`, `confirmacao` → 302 `/admin/login?senha=redefinida`, `?erro=senha` ou `/admin/recuperar-senha?erro=link` |
| `GET /conta/entrar`, `/conta/cadastro`, `/conta/verificar`, `/conta/recuperar-senha`, `/conta/redefinir-senha` | view (`view_conta.php`) | público | o `<app-conta>` escolhe o formulário pelo caminho |
| `POST /conta/entrar` | `ControllerCliente::autenticar` | público + CSRF | form `email`, `password`, `conectado`, `voltar` → 302 para o `voltar` (caminho interno da loja) ou `/`; erro → `/conta/entrar?erro=1` / `bloqueado` / `interno` (mantém o `&voltar=`) |
| `POST /conta/cadastro` | `ControllerCliente::cadastrar` | público + CSRF | form `nome`, `email`, `senha`, `confirmacao`, `voltar` → 302 `/conta/entrar?cadastro=1` (igual com e-mail novo ou existente), ou `/conta/cadastro?erro=nome` / `email` / `senha` / `bloqueado` / `interno` |
| `POST /conta/verificar` | `ControllerCliente::verificar` | público + CSRF | form `token` → 302 `/conta/verificar?verificado=1`, `?erro=link` ou `?erro=interno` |
| `POST /conta/sair` | `ControllerCliente::sair` | CSRF | → 302 `/` (encerra a sessão e o "Manter conectado") |
| `POST /conta/recuperar-senha` | `ControllerSenha::recuperarConta` | público + CSRF | form `email` → 302 `/conta/recuperar-senha?enviado=1` |
| `POST /conta/redefinir-senha` | `ControllerSenha::redefinirConta` | público + CSRF | form `token`, `senha`, `confirmacao` → 302 `/conta/entrar?senha=redefinida`, `/conta/redefinir-senha?token=...&erro=senha` ou `/conta/recuperar-senha?erro=link` |
| `GET /api/clientes/atual` | `ControllerCliente::atual` | cliente | `ModelUsuario` (com `verificado`); sem login 401 sem criar sessão (a navbar da loja não redireciona) |
| `POST /api/clientes/reenviar-verificacao` | `ControllerCliente::reenviarVerificacao` | cliente | → 204; 422 já confirmado; 429 pedido há menos de 5 minutos |
| `GET /api/catalogo/produtos` | `ControllerHome::produtos` | público | `ModelProduto[]` |
| `GET /api/carrinho` | `ControllerCarrinho::listar` | público | `ModelCarrinho[]` (sem cookie: `[]`) |
| `POST /api/carrinho/adicionar` / `alterar` | `::adicionar` / `::alterar` | público + CSRF | `id_variacao`, `quantidade` (≥ 1; adicionar soma, alterar define) → `ModelCarrinho[]` |
| `POST /api/carrinho/remover` | `::remover` | público + CSRF | `id_variacao` → `ModelCarrinho[]` |
| `POST /api/frete/cotar` | `ControllerFrete::cotar` | público + CSRF | `cep` → `ModelCotacao[]` (`meta` = aviso quando o Melhor Envio falhou e só sobrou a retirada); 422 CEP inválido ou carrinho sem itens disponíveis; 503 sem nenhuma opção |
| `POST /api/pedidos/criar` | `ControllerPedido::criar` | cliente + CSRF | `chave` (UUID novo a cada tentativa de checkout), `nome`, `email`, `telefone`, `cpf`, `frete` (o `codigo` de uma opção do `POST /api/frete/cotar`) e, fora da retirada, `cep`, `logradouro`, `numero`, `complemento?`, `bairro`, `cidade`, `uf` → 201 `ModelPedido` (mesma `chave`: 200 com o pedido já criado); 403 e-mail não confirmado; 422 por campo, carrinho vazio, item indisponível (`item-<idVariacao>`) ou frete não encontrado |
| `GET /api/pedidos` | `ControllerPedido::listar` | cliente | `ModelPedido[]` do cliente logado, do mais novo ao mais antigo, com os itens |
| `GET /api/transportadoras` | `ControllerTransportadora::listar` | admin | `ModelTransportadora[]` |
| `POST /api/transportadoras/salvar` | `::salvar` | admin | `id?`, `nome`, `tipo` (1/2), `ativo`, `prazo_extra`, `cep`, `servicos`, `descricao` → 201/200 `ModelTransportadora` |
| `POST /api/transportadoras/remover` | `::remover` | admin | `id` → 204; retirada responde 422 |
| `GET /api/tamanhos`, `/api/cores`, `/api/modelagens` | `Controller<Opção>::listar` | público | `{id, nome, hex?}[]` (models das opções) |
| `POST /api/<opção>/salvar` | `::salvar` | admin | `id?`, `nome` (+ `hex` na cor, `ordem?` no tamanho) → o model salvo |
| `POST /api/<opção>/remover` | `::remover` | admin | `id` → 204, ou 409 se em uso |
| `GET /api/produtos` | `ControllerProduto::listar` | admin | `ModelProduto[]` |
| `POST /api/produtos/cadastrar` | `::cadastrar` | admin | multipart: `nome`, `sku`, `modelagem`, `preco`, `preco_promocional`, `status`, `descricao`, `tamanhos[]`, `imagens[]` → 201 `ModelProduto` |
| `POST /api/produtos/alterar` | `::alterar` | admin | multipart: `id` + os campos do cadastro; com `imagens_editadas=1`, `ordem_imagens[]` é a galeria final em ordem (a primeira é a capa): nome do arquivo de uma imagem atual ou `nova` para cada arquivo de `imagens[]`; as atuais fora da lista são apagadas → `ModelProduto` |
| `POST /api/produtos/remover` | `::remover` | admin | `id` → 204 |
| `GET /api/loja` | `ControllerLoja::obter` | público | `ModelLoja` (identidade, filtros, WhatsApp e `modal*`/`modalTexto*` do modal do produto) |
| `POST /api/loja/salvar` / `filtros` / `redes` / `card` / `modal` | `ControllerLoja` | admin | identidade (multipart: nome, sigla, `texto_rodape` (texto do rodapé), logo, cor, fundos da página e de cards/menus (`cor_`/`seguir_`/`percentual_` + `pagina`/`cards`: cor fixa ou a cor principal com branco, via `Utils\CorUtils`), `fonte` (uma das `ModelLoja::FONTES`, 10 da web pelo Google Fonts e 10 padrão do sistema) e `tamanho_fonte` (10 a 20 px, tamanho base no `html`)) / filtros / redes sociais (`whatsapp`, `instagram` sem "@", `mensagem_flutuante` (botão flutuante do catálogo), `mensagem_produto` (botão do detalhe do produto)) / card do produto no catálogo (sim/não de preço, `desconto` (selo e preço antigo riscado), `selo` (mostra a tag na imagem, se `desconto` estiver ligado), cores, tamanhos, modelagem, SKU, descrição, `oferta` (percentual no selo), segunda imagem e últimas unidades; `texto_oferta`; `posicao_oferta`, um dos 4 cantos) / modal do produto (sim/não de cada informação e as frases fixas; `informativo` é a mensagem informativa) → `ModelLoja` |
| `GET /api/estoque` | `ControllerEstoque::listar` | admin | `ModelVariacao[]` |
| `POST /api/estoque/remover` | `::remover` | admin | `id` (variação) → 204; o histórico dela sai em cascata |
| `POST /api/estoque/movimentar` | `::movimentar` | admin | `id_variacao?` (edição), `id_produto`, `cor`, `tamanho` (nomes), `tipo` (1/2/3 ou "Entrada"/"Saída"/"Ajuste de inventário"), `quantidade`, `referencia`, `observacoes` → `ModelVariacao` |
| `GET /api/painel/resumo` / `alertas` / `recentes` | `ControllerDashboard` | admin | `ModelResumo` / `ModelVariacao[]` / `ModelProduto[]` |
| `GET /api/usuarios/atual` | `ControllerUsuario::atual` | admin | `ModelUsuario` (sem senha) |
| `POST /api/usuarios/cadastrar` | `::cadastrar` | admin | `nome`, `email`, `senha`, `tipo?` → 201 `ModelUsuario` |
| `POST /api/usuarios/alterar-nome` | `::alterarNome` | admin | `nome` → `ModelUsuario` (o usuário logado) |
| `POST /api/usuarios/alterar-senha` | `::alterarSenha` | admin | `senha_atual`, `senha`, `confirmacao` → 204 |

- Todo POST envia o token CSRF (cabeçalho `X-Token-Csrf` no `$http`, campo `token_csrf` em formulário). Token inválido: formulário nativo volta para `/admin/login?erro=sessao` (nas telas `/conta/...`, para `/conta/entrar?erro=sessao`); chamada que espera JSON (`HttpRequest::isEsperaJson`) recebe 403 com o cabeçalho `X-Token-Csrf-Invalido: 1`.
- JSON inválido (inclusive fora de UTF-8) responde 400.
- `->admin()` confere no banco se o usuário da sessão é administrador. Sem login: 401 (API) ou redireciona para o login (tela). Logado sem ser admin: 403 (API) ou redireciona para `/` (tela). `->cliente()` faz o mesmo para o cliente (`isCliente()`): sem login 401 ou `/conta/entrar?voltar=...`; administrador recebe 403 ou volta para `/`.
- **Login de cliente x administrador:** os dois usam a tabela `usuario` (tipo 0 admin, 1 cliente), a mesma sessão (`Sessao::iniciarUsuario`), os mesmos limites e o mesmo "Manter conectado", mas entram por telas separadas: o admin só por `/admin/login` (vai para o painel) e o cliente só por `/conta/entrar` (volta para a loja); quem usa a tela do outro tipo recebe "login incorreto". O cliente nunca passa em `->admin()` e o admin nunca passa em `->cliente()`. O cliente pode navegar e montar o carrinho sem confirmar o e-mail; o pedido exige `isVerificado()` (403).
- **Formato do JSON** (`jsonSerialize` dos models), com chaves no formato que o front já usa:
  - `ModelProduto`: formato único para painel e catálogo: `{id, nome, sku, modelagem, resumoCores, preco, precoPromocional, status, estoqueTotal, capa, descricao, peso, altura, largura, comprimento, cores: [{nome, hex, estoque: {"P": 3}, variacoes: {"P": 12}}], tamanhos: ["P", "M"] (grade), imagens}`; peso em kg e medidas em cm (o painel usa na edição); `variacoes` é o id da variação por tamanho (o que o carrinho envia); `estoqueTotal` é o físico (painel) e `cores[].estoque` é o disponível (físico menos reservas ativas; o catálogo e o "últimas unidades" do card usam esse).
  - `ModelVariacao`: `{id, idProduto, nomeProduto, sku, cor, tamanho, quantidade, reservado, disponivel}`; `quantidade` é o físico (a tabela de estoque do painel mostra "N reservada(s)" abaixo dele).
  - `ModelPedido`: `{id, situacao, situacaoDescricao, pagamento, nome, email, telefone, cpf, cep, logradouro, numero, complemento, bairro, cidade, uf, transportadora, servico, prazo, retirada, subtotalBruto, desconto, subtotal, frete, total, expiraEm, criadoEm, itens}`; `cpf` sai mascarado (`***.456.789-**`), a `chave` não sai; valores em reais.
  - `ModelItem`: `{id, idVariacao, idProduto, produto, sku, cor, hex, tamanho, capa (URL ou null), preco, precoNormal, quantidade, subtotal}` (fotografia; os ids viram `null` se o cadastro for excluído).
  - `ModelCarrinho`: `{idVariacao, idProduto, nome, capa, cor: {id, nome, hex}, tamanho, quantidade, preco, subtotal, precoNormal, subtotalNormal, economia, estoque, disponivel}`; valores em reais calculados no servidor em centavos (`preco` é o cobrado, `precoNormal` o sem promoção, `economia` a diferença da linha × quantidade); `estoque` é o máximo que pode ser comprado (0 se o produto saiu de publicado); `disponivel` = publicado e quantidade ≤ estoque.
  - `ModelTransportadora`: `{id, nome, tipo (1/2/3), ativo, prazoExtra, cep, servicos, descricao}`.
  - `ModelCotacao` (sem tabela): `{codigo, transportadora, servico, valor, prazo, idTransportadora, retirada, descricao}`; `prazo` em dias úteis já com os dias de separação; `codigo` é `me-<transportadora>-<serviço>` ou `retirada-<id>`.
  - Opções: `{id, nome, hex?}`.
  - `ModelUsuario`: `{id, nome, email, tipo, tipoDescricao, verificado}`, sem senha.
- **Administrador:** o inicial vem de `dados_iniciais.sql` (já confirmado). Outros usuários são criados pela rota `POST /api/usuarios/cadastrar` (só admin). Clientes se cadastram sozinhos em `/conta/cadastro`.

### Persistência: visibilidade
`getModelsBySql`, `getModelBySql` e `getModelByColumnValue` são `protected`: SQL só existe dentro da persistência, nunca no controller. Listas com ordem própria sobrescrevem `getAllModels()` (ex.: tamanhos por `ordem`, cores por `nome`). Buscas específicas seguem o padrão `getById`, `getByNome`, `getByEmail`, `getBySku`, `getByProduto`...

### Utils (mapeamento)

| Classe | Arquivo | Para que serve | Principais métodos |
|---|---|---|---|
| `Conexao` | `conexao.php` | Conexão PDO única por requisição e transações | `get()`, `iniciarTransacao()`, `confirmarTransacao()`, `desfazerTransacao()`, `isTransacaoAtiva()`, `isDeadlock()` (algum SQL da transação atual caiu em deadlock, 1213/40001, marcado pelo `Query`; o banco já a desfez e quem a abriu pode repetir uma vez), `close()` (desfaz transação aberta) |
| `Query` | `query.php` | Executa SQL parametrizado; bind com tipo PDO automático (null/bool/int/string) | `fetch` (linha ou `null`), `fetchAll` (linhas, `[]` sem resultado, `null` em erro), `executeSql` (`bool`), `executeUpdate` (linhas encontradas ou `null`), `executeInsert` (id ou `null`), `isErro()` (o último SQL falhou), `isDuplicidade()` (chave única, 1062) |
| `Coluna` | `coluna.php` | Mapeamento coluna ↔ propriedade usado pela `PersistenciaPadrao` | `primaryKey()`, `autoIncrement()`, `notNull()`, `foreignKey()`, `somenteLeitura()`, `setTamanho()` |
| `Log` | `log.php` | Grava erros em `logs/error_log.txt` (pasta bloqueada por `.htaccess` e fora do git); acima de 5 MB vira `error_log.txt.1` | `Log::erro($mensagem, $ex = null)` |
| `Sanitizacao` | `sanitizacao.php` | Limpa e converte a entrada; inválido vira `null` | `texto`, `inteiro`, `decimal` (aceita `10,5` e `1.234,56`), `email`, `booleano`, `listaTexto` (lista; itens inválidos descartados) |
| `Validate` | `validate.php` | Validação encadeável; um erro por campo (mantém o primeiro) | `required`, `email`, `min`, `max`, `password` (8 caracteres a 72 bytes, limite do bcrypt), `cpf` (11 dígitos e os dois verificadores; o CPF nunca entra na mensagem), `addError`, `check()`, `getErrors()` (mapa campo => mensagem) |
| `HttpRequest` | `http_request.php` | Lê a requisição atual (valores crus) | `getMetodo`, `getIp` (`REMOTE_ADDR`; `X-Forwarded-For` só de `PROXIES_CONFIAVEIS`), `isHttps` (idem para `X-Forwarded-Proto`), `isGet`, `isPost`, `getCaminho` (path sem query e sem `/` final), `getCaminhoComQuery` (cru, sem host, para redirecionar), `isApi` (caminho em `/api`), `getQuery`, `getParametro` (JSON ou POST), `getJson` (objeto ou `null`), `getHeader`, `getContentType`, `isCorpoExcedido` (passou do `post_max_size`: o roteador responde 413) |
| `HttpResponse` | `http_response.php` | Envia a resposta JSON padrão, uma vez por requisição | `sucesso($dados, $status, $meta)`, `erro($mensagem, $status, $detalhes)`, `semConteudo()`, `setHeader()` |
| `RespostaSucesso` / `RespostaErro` | `resposta_sucesso.php` / `resposta_erro.php` | Objetos de resposta: `{data, meta}` e `{error:{code, message, details}}` | getters/setters + `jsonSerialize()` |
| `HttpStatus` | `http_status.php` | Constantes de status HTTP | `OK`, `CREATED`, `NO_CONTENT`, `BAD_REQUEST`, `UNAUTHORIZED`, `FORBIDDEN`, `NOT_FOUND`, `UNPROCESSABLE_ENTITY`... |
| `Json` | `json.php` | `json_encode`/`json_decode` com as opções do projeto | `encode` (mantém acentos, lança `JsonException`), `decode` (objetos `stdClass` ou `null`) |
| `Criptografia` | `criptografia.php` | Senhas e tokens | `gerarHash`, `verificarSenha`, `precisaNovoHash`, `gerarToken`, `hashToken` (SHA-256 para guardar tokens no banco), `compararToken` (tempo constante) |
| `Sessao` | `sessao.php` | Sessão com cookie seguro (httponly, samesite, secure em HTTPS), expiração por inatividade e CSRF; só é criada quando algo é gravado | `retomar` (só com cookie), `iniciar` (cria), `get`/`set`/`remover`, `iniciarUsuario($id, $assinatura)` (regenera id; a assinatura da senha derruba a sessão se a senha mudar), `atualizarAssinatura` (após trocar a senha, mantém esta sessão), `getIdUsuario`, `getAssinatura`, `isLogado`, `encerrar`, `getTokenCsrf`, `validarTokenCsrf` |
| `Cookie` | `cookie.php` | Cookies com httponly, samesite=Lax e secure em HTTPS | `get`, `set($nome, $valor, $segundos)`, `remover` |
| `Mail` | `mail.php` | E-mail em texto puro UTF-8 pela função `mail()` do PHP, remetente do `config.php` (o servidor precisa ter envio configurado) | `setPara`, `setAssunto`, `setMensagem`, `enviar()` (`false` + Log se falhar) |
| `DateUtils` | `date_utils.php` | Datas no formato do banco | `currentDate`, `currentTime`, `currentDateTime`, `currentDateTimeMaisMinutos`, constantes `FORMATO_*`. A conexão usa o mesmo fuso do PHP (`SET time_zone`), então `NOW()` do banco e as datas do PHP batem |
| `StringBuilder` | `string_builder.php` | Concatenação encadeada (ignora só `null`) | `newInstance`, `append`, `appendSeparator`, `toString` |
| `HttpCliente` | `http_cliente.php` | Chamadas HTTPS a APIs externas por cURL: só HTTPS, sem seguir redirecionamento, timeouts de 5 s (conexão) e 10 s (total), TLS sempre verificado (no Windows sem `curl.cainfo`, usa os certificados do sistema com `CURLSSLOPT_NATIVE_CA`); JSON pelo `Json`; falha de transporte vai para o `Log` só com o host (nunca cabeçalhos/tokens) | `getJson`, `postJson($url, $dados, $cabecalhos)`, `getStatus`, `getCorpo` (decodificado), `isErro` (transporte), `isSucesso` (2xx) |
| `MelhorEnvio` | `melhor_envio.php` | Cotação no Melhor Envio (`POST /api/v2/me/shipment/calculate`, sandbox ou produção pelo `config.php`), sem SDK, com `Authorization: Bearer` e `User-Agent: Veste (<e-mail>)`; cada item do carrinho vai em `products` (largura, altura, comprimento, peso, valor segurado = preço cobrado, quantidade) e o próprio Melhor Envio monta os pacotes; descarta serviços com `error`, sem preço ou fora dos `servicos` da transportadora; usa `custom_price`/`custom_delivery_time`; recusa (401/422...) vai para o `Log` com o status e a mensagem da API | `isConfigurado()`, `cotar($transportadora, $cepDestino, $itens)` (`ModelCotacao[]`, `[]` ou `null` se falhou) |
| `Dinheiro` | `dinheiro.php` | Dinheiro em centavos inteiros, sem float nas contas | `paraCentavos` (decimal do banco `"123.45"` → `12345`; inválido `null`), `multiplicar`, `somar`, `paraDecimal` (centavos → reais, só para o JSON), `paraTexto` (centavos → `"123.45"`, sem float, para gravar no banco) |
| `Route` | `route.php` | Modelo de uma rota do `ControllerRoute` | `TYPE_GET`, `TYPE_POST`, `TYPE_VIEW`, `admin()`/`isAdmin()`, `cliente()`/`isCliente()`, `isMetodoAceito($metodo)` + getters/setters |
| `Ambiente` | `ambiente.php` | Configuração da requisição chamada pelo `index.php` | `configurar()` (buffer de saída, fuso e `CABECALHOS_SEGURANCA` + HSTS em HTTPS), `redirecionarHttps()` (com `FORCAR_HTTPS`, 301 para `URL_SITE` + caminho e query; nunca usa o Host da requisição; `URL_SITE` sem `https://` só registra no `Log`), `isArquivoPublico()` (servidor embutido: arquivo de `public/` com extensão de `EXTENSOES_PUBLICAS` servido direto), `encerrarResposta()` (PHP-FPM: entrega a resposta e o script continua; usado para o e-mail de recuperação não revelar pelo tempo se o e-mail existe) |
| `TratamentoErro` | `tratamento_erro.php` | Tratadores globais de erro/exceção/erro fatal (registrados no `index.php`) | `registrar()` |

Exemplo de leitura, validação e resposta em um controller:

```php
$request = new HttpRequest();
$nome = Sanitizacao::texto($request->getParametro("nome"));
$preco = Sanitizacao::decimal($request->getParametro("preco"));

$validate = new Validate();
$validate->required("nome", $nome)->max("nome", $nome, 100)->required("preco", $preco);

$response = new HttpResponse();
if (!$validate->check()) {
    $response->erro("Verifique os dados informados.", HttpStatus::UNPROCESSABLE_ENTITY, $validate->getErrors());
    return;
}
```

Transação (na camada de regra, conferindo cada retorno, pois o `Query` não lança exceção):

```php
if (!Conexao::iniciarTransacao()) {
    return null;
}
try {
    if ($persistenciaProduto->insere($produto) === null) {
        Conexao::desfazerTransacao();
        return null;
    }
    Conexao::confirmarTransacao();
    return $produto;
} catch (Exception $ex) {
    Conexao::desfazerTransacao();
    Log::erro("Erro ao gravar produto", $ex);
    return null;
}
```

Regras das utilitárias:
- Serialização para JSON: objetos com propriedades `private` saem como `{}`, por isso todo model devolvido pela API implementa `JsonSerializable` e lista só o que pode sair (nunca senha ou hash).
  - O `jsonSerialize()` fica sem tipo de retorno, com o atributo `#[ReturnTypeWillChange]` (e `use ReturnTypeWillChange;` no topo), que silencia o aviso do PHP 8.1+.
  - O array devolvido pelo `jsonSerialize` é só o formato entregue ao `json_encode` e nunca circula pelo código.
- A sessão guarda o id do usuário e a assinatura da senha (`ModelUsuario::getAssinaturaSessao`). Rotas protegidas carregam o usuário do banco, conferem a assinatura e `isAdmin()`/`isCliente()` no servidor. Sem sessão, `ControllerPadrao::getUsuarioLogado` tenta o token "Manter conectado" do cookie (de administrador ou cliente).
- `Sessao::retomar()`/`iniciar()` precisam rodar antes de qualquer saída (echo/HTML); se já houve saída, a sessão não inicia e o motivo vai para o log.
- Toda rota que escreve no banco valida o token CSRF (`Sessao::validarTokenCsrf`), vindo de campo oculto no formulário ou do cabeçalho `X-Token-Csrf` no `$http`.
- Extensões PHP obrigatórias: `pdo_mysql`, `mbstring` (usada pelo `Validate`) e `curl` (`HttpCliente`). No Windows, sem `curl.cainfo` no `php.ini` o `HttpCliente` usa os certificados do sistema; em servidor Linux, o CA do sistema já vem configurado.

Upload de imagens: `Upload::validarImagem($arquivo, $validate, $campo)` aceita JPG, PNG ou WEBP de até 5 MB (tipo conferido pelo conteúdo com `getimagesize`) e registra o erro no `Validate`. `Upload::salvarImagem($arquivo, $diretorio)` grava com nome aleatório e devolve o nome, ou `null` se falhar. `Upload::remover($diretorio, $nome)` apaga o arquivo. Os arquivos chegam como `ArquivoUpload`, por `HttpRequest::getArquivos($campo)`.

### Banco de dados
Schema `luciloja` (utf8mb4, InnoDB), scripts em `scripts/criar_tabelas.sql` e `scripts/dados_iniciais.sql`. Tabelas com nome de uma palavra só (ver "Nomes de uma palavra só"); colunas em snake_case; chave estrangeira `id_<tabela>`.

**Alterações no banco** (regra fixa: aplique sempre, sem esperar pedido): toda mudança de estrutura é aplicada direto no banco local de desenvolvimento com `ALTER TABLE`/`CREATE TABLE` (o Claude pode executar, usando o PDO com as credenciais do `config.php`, pois não há cliente `mysql` instalado). Na mesma alteração, a mudança SEMPRE entra também nos scripts: `criar_tabelas.sql` com a tabela/coluna já no formato final (o script cria o banco do zero) e `dados_iniciais.sql` com os dados padronizados novos (opções, configurações padrão). Banco e scripts nunca ficam diferentes. Toda tabela ou coluna nova (e toda funcionalidade nova que grave dados) também entra na massa de teste `dados_teste.sql` (raiz, fora do git: limpa o schema e recria ~25 produtos com imagens, grade, estoque variado e histórico, usuários, loja, banner e transportadoras).

| Tabela | Colunas | Model / Persistência | Regras no model |
|---|---|---|---|
| `tamanho` | id, nome (6, único), ordem | `ModelTamanho` / `PersistenciaTamanho` | lista por `ordem` |
| `modelagem` | id, nome (30, único) | `ModelModelagem` / `PersistenciaModelagem` | |
| `cor` | id, nome (30, único), hex (`#rrggbb`) | `ModelCor` / `PersistenciaCor` | |
| `usuario` | id, nome, email (único), senha (hash), tipo, verificado_em (NULL = e-mail não confirmado), criado_em | `ModelUsuario` / `PersistenciaUsuario` | `TIPO_ADMIN = 0`, `TIPO_CLIENTE = 1`, `isAdmin()` e `isCliente()` (só tipo numérico; `null`/texto nunca viram admin nem cliente), `isVerificado()`, `getAssinaturaSessao()`; `verificado_em` é só leitura no mapeamento (o `altera` não desfaz a confirmação) e só o `PersistenciaUsuario::marcarVerificado` grava (`COALESCE`, mantém a primeira) |
| `produto` | id, nome, sku (único, opcional), id_modelagem, preco, preco_promocional, status, descricao, peso (DECIMAL(6,3), kg, padrão 0.300), altura, largura, comprimento (cm, padrão 2 × 20 × 30), criado_em, atualizado_em — CHECKs de peso (> 0 e ≤ 30) e medidas (1 a 100) | `ModelProduto` / `PersistenciaProduto` | `STATUS_RASCUNHO = 0`, `STATUS_PUBLICADO = 1`, `PESO_PADRAO`/`ALTURA_PADRAO`/`LARGURA_PADRAO`/`COMPRIMENTO_PADRAO`, `PESO_MAXIMO`, `MEDIDA_MAXIMA`, `isPromocao()`, `getPrecoEfetivo()`, `getPrecoEfetivoCentavos()` e `getPrecoCentavos()` (contas de dinheiro), `getEstoqueTotal()`, `getUrlCapa()`; relacionamentos `modelagem`, `variacoes`, `imagens` (não são colunas) |
| `imagem` | id, id_produto, arquivo (nome gerado no upload), ordem (0 = capa) | `ModelImagem` / `PersistenciaImagem` | `isCapa()` |
| `variacao` | id, id_produto, id_cor, id_tamanho, quantidade (físico) — único por produto × cor × tamanho | `ModelVariacao` / `PersistenciaVariacao` | `LIMITE_ESTOQUE_BAIXO = 5`, `isSemEstoque()`, `isEstoqueBaixo()` (pelo físico), `getDisponivel()` (físico − `reservado`, nunca negativo); relacionamentos `produto`, `cor`, `tamanho` e `reservado` (sem coluna, `carregarReservado($variacoes)`, já chamado pelo `getAgrupadasPorProduto`); `bloquear($ids)` trava em id crescente |
| `grade` | id, id_produto, id_tamanho — único por produto × tamanho: os tamanhos que o produto tem, independente do estoque | `ModelGrade` / `PersistenciaGrade` | `ModelProduto::getTamanhos()` (relacionamento `tamanhos`); o modal do catálogo e a movimentação de estoque só usam esses tamanhos |
| `estoque` | id, id_variacao, id_usuario, tipo, quantidade, saldo_resultante, referencia, observacoes, criado_em | `ModelEstoque` / `PersistenciaEstoque` | `TIPO_ENTRADA = 1`, `TIPO_SAIDA = 2`, `TIPO_AJUSTE = 3`, `isTipoValido()`, `calcularSaldo($atual)`, `getQuantidadeMinima()` |
| `carrinho` | id, chave (hash SHA-256 do token do cookie `LUCICARRINHO`), id_variacao (cascata), quantidade (≥ 1), criado_em, atualizado_em — único por chave × variação (também é o índice da chave) | `ModelCarrinho` / `PersistenciaCarrinho` | `MINUTOS_COOKIE = 43200`, `LIMITE_ITENS = 30`, `isTokenValido()`, `gerarToken()`, `getChavePorToken()`, `getEstoqueDisponivel()`, `isDisponivel()`, `getPrecoCentavos()`, `getSubtotalCentavos()`; relacionamento `variacao` (com produto, cor e tamanho) |
| `transportadora` | id, nome (60), tipo, ativo, prazo_extra (0 a 30), cep (CHAR(8), NULL na retirada), servicos (100; ids do Melhor Envio "1,2", NULL = todos), descricao (300, endereço e horário da retirada) — índice único na expressão `CASE WHEN tipo = 3 THEN 3 END` (uma só retirada); CHECKs de tipo, ativo, prazo e formato do CEP | `ModelTransportadora` / `PersistenciaTransportadora` | `TIPO_MELHOR_ENVIO = 1`, `TIPO_MANUAL = 2` (reservado para o cadastro futuro com tabela própria; ainda não cota), `TIPO_RETIRADA = 3`, `isTipoCadastravel()`, `isCepValido()`, `normalizarServicos()`, `getListaServicos()`, `isServicoAceito()`; `getAtivas()` na persistência; `dados_iniciais.sql` cria o Melhor Envio e a retirada desativados |
| `pedido` | id, id_usuario (RESTRICT), situacao, pagamento, chave (CHAR(36), única com id_usuario), nome, email, telefone (10–11 dígitos), cpf (CHAR(11), só dígitos), cep, logradouro, numero, complemento, bairro, cidade, uf (todos NULL na retirada; um CHECK exige o endereço fora dela), id_transportadora (SET NULL), transportadora, servico, prazo, retirada (0/1), subtotal_bruto, desconto, frete, total (DECIMAL(10,2)), expira_em, criado_em, atualizado_em — índices (situacao, criado_em) e (id_usuario, criado_em) para relatório | `ModelPedido` / `PersistenciaPedido` | `SITUACAO_AGUARDANDO = 1`, `SITUACAO_PAGO = 2`, `SITUACAO_CANCELADO = 3`, `SITUACAO_EXPIRADO = 4` (a E13 amplia; o CHECK do banco também), `PAGAMENTO_PIX_MANUAL = 1`, `MINUTOS_RESERVA = 120`, `UFS`, `isChaveValida()`, `isTelefoneValido()`, `isUfValida()`, `calcularTotais($freteCentavos)` (bruto = soma dos preços normais, desconto = bruto − cobrado, total = bruto − desconto + frete, em centavos), `getCpfMascarado()`; relacionamento `itens` (`PersistenciaPedido::carregarItens`, uma consulta); `getByUsuarioChave`, `getByUsuario`. Fotografia: nada é relido do cadastro; o pedido é gravado só com `insere` (nunca `altera`: a E13 muda a situação por transição condicional) |
| `item` | id, id_pedido (CASCADE), id_variacao (SET NULL), id_produto (SET NULL), produto, sku, cor, hex, tamanho, capa (nome do arquivo ou NULL), preco (cobrado), preco_normal, quantidade (≥ 1), subtotal | `ModelItem` / `PersistenciaItem` | fotografia do produto na compra (o histórico sobrevive à exclusão da variação ou do produto); `getUrlCapa()`; `getAgrupadosPorPedido($ids)`. Ainda sem custo (o produto não tem custo; fica para a E64) |
| `reserva` | id, id_pedido (CASCADE), id_variacao (CASCADE), quantidade (≥ 1), expira_em, criado_em — única por pedido × variação; índice (id_variacao, expira_em) | `ModelReserva` / `PersistenciaReserva` | `getReservadoPorVariacao($ids)`: mapa id da variação => unidades, numa consulta agregada, só `expira_em > NOW()` e pedido em `SITUACAO_AGUARDANDO` |
| `token` | id, id_usuario, tipo (CHECK 1 a 3), seletor (único), validador (hash SHA-256), expira_em, criado_em | `ModelToken` / `PersistenciaToken` | `TIPO_CONECTADO = 1` (30 dias), `TIPO_SENHA = 2` (60 min), `TIPO_VERIFICACAO = 3` (confirmação do e-mail, 24 h; reenvio a cada 5 min), `gerarTokenPublico()`, `isTokenPublicoValido()`, `isFormatoValido()`; `PersistenciaToken::getValido($token, $tipo)` confere formato, tipo, validade e validador |
| `login` | id, email, ip, tipo, sucesso, criado_em — histórico das tentativas com limite (dia, hora e IP): tipo 1 senha (login e senha atual em "Minha conta"), 2 cadastro, 3 recuperação de senha | `ModelLogin` / `PersistenciaLogin` | `TIPO_LOGIN = 1`, `TIPO_CADASTRO = 2`, `TIPO_RECUPERACAO = 3`; senha: `MINUTOS_BLOQUEIO = 15`, `LIMITE_POR_EMAIL_IP = 5` (desde o último sucesso do par), `LIMITE_POR_IP = 20` (todas as falhas do IP na janela, nenhum sucesso zera), `isBloqueado()`; cadastro e recuperação por IP em `MINUTOS_LIMITE_IP = 60`: `LIMITE_CADASTRO_POR_IP = 5` (`isCadastroBloqueado`), `LIMITE_RECUPERACAO_POR_IP = 10` (`isRecuperacaoBloqueada`), contando todas as tentativas do tipo; contagens já incluem a tentativa atual e `null` (erro) bloqueia, com `NOW()` do banco. No `ControllerPadrao`: `registrarTentativa($email, $tipo)`, `isTentativaBloqueada`, `isCadastroBloqueado`, `isRecuperacaoBloqueada`, `confirmarTentativa`. Retenção `DIAS_RETENCAO = 180`: sem tarefa agendada, 1 em `CHANCE_LIMPEZA = 100` chamadas do `registrarTentativa` (fora de transação) roda `PersistenciaLogin::removerAntigos()`; falha só vai para o `Log` |

- Apagar produto apaga em cascata imagens, grade, variações, movimentações, os itens de carrinho e as reservas delas; os itens de pedido ficam (ids NULL). A E09 vai bloquear a exclusão de produto vendido. Cor, tamanho e modelagem em uso não podem ser apagados (FK restrita).
- **Disponível e reserva** (regra fixa): disponível = `variacao.quantidade` (físico) − soma das reservas com `expira_em > NOW()` de pedidos ainda em `SITUACAO_AGUARDANDO`. Não há coluna nem tarefa agendada: a reserva vencida, ou de pedido que saiu do aguardando, simplesmente deixa de contar. Catálogo, carrinho (adicionar/alterar/listar), cotação e pedido usam o disponível; o painel (tabela de estoque, resumo e alertas) continua no físico e mostra o reservado. Saída ou ajuste de estoque não deixa o físico abaixo do reservado ativo. Na E13, pagar = baixa do físico + apagar as linhas da reserva do pedido na mesma transação; cancelar/expirar só muda a situação (a reserva para de contar sozinha).
- **Travas** (regra fixa): quem decide estoque trava as variações com `FOR UPDATE` em id crescente (`PersistenciaVariacao::bloquear`) antes de qualquer outra leitura na transação; assim o reservado lido depois já inclui o que outra compra gravou. Transições de pedido (E13) travam pedido → variações, nessa ordem. Deadlock (`Conexao::isDeadlock`) repete a transação uma vez. Chamadas externas (cotação, e-mail) ficam fora da transação.
- **Idempotência do pedido:** a tela gera uma `chave` (UUID) por tentativa de checkout; a mesma chave do mesmo cliente devolve o pedido existente (200), inclusive no duplo envio simultâneo (conferida de novo depois da trava e pela UNIQUE `(id_usuario, chave)`).
- Estoque total, situação (Disponível / Estoque baixo / Sem estoque), resumo e alertas do painel são calculados a partir de `variacao`, não têm coluna. O resumo é o `ModelResumo`, um model sem tabela; cada opção de frete cotada é um `ModelCotacao`, também sem tabela.
- Tudo em português: tabelas, colunas, propriedades e as chaves do JSON (`jsonSerialize`). Siglas e termos técnicos ficam como estão (`sku`, `hex`, `status`). O produto não tem categoria: os atributos são modelagem, cor e tamanho.
- Tokens de "Manter conectado", de redefinição de senha e de confirmação do e-mail ficam na tabela `token`: o usuário recebe seletor + validador (88 hex) e o banco guarda só o hash do validador.

## Front-end: como funciona

- Cada `view/*.php` carrega as bibliotecas de `public/lib/`, o CSS de cada componente, os JS dos componentes e o módulo raiz, e declara um único elemento raiz (`<app-catalogo>`, `<app-carrinho>`, `<app-conta>`, `<app-painel>`, `<app-login>`, `<app-erro-pagina>`).
- Módulos raiz em `public/app/<tela>.app.js` (`catalogo`, `carrinho`, `conta`, `login`, `painel`, `erro`) apenas listam dependências e se chamam `luci.app.<tela>` (o `ng-app` da view). Os demais módulos usam o prefixo `luci.` (`luci.core`, `luci.navbar`, `luci.modal-produto`).
- `public/core/` é a base de todas as telas; `public/services/` tem as regras e chamadas da API por assunto. Todos os serviços são registrados no `luci.core`.
- `core.module.js`: constante `CATALOGO_CONFIG` (20 itens por página, imagem padrão de produto: ícone genérico em cinza, usado pela diretiva `img-fallback` quando o produto não tem imagem ou ela não carrega), constante `LOJA` (lida da `<meta name="loja">`; inclui o card do produto, que o catálogo já recebe configurado (`LojaService.cardDaPagina`), e as redes sociais: número do WhatsApp, @ do Instagram (link no rodapé do catálogo) e frase do botão flutuante, editados em Personalizar site → Redes sociais e gravados na tabela `loja` por `POST /api/loja/redes`; a mensagem do botão do WhatsApp do modal do produto também fica em Redes sociais (a seção do modal só tem a prévia), com as variáveis `{produto}`, `{cor}`, `{tamanho}` e `{modelagem}` trocadas em `LojaService.montarMensagemProduto`; trecho entre vírgulas com variável sem valor some), constante `PAINEL_CONFIG` (10 linhas por página nas tabelas do painel), filtro `brl`, diretivas `img-fallback` e máscaras de campo (`criarMascara`): `mascara-moeda` (valor digitado da direita para a esquerda no formato 0,00; model número ou `null`), `mascara-inteiro` (só dígitos, até 6; model inteiro ou `null`) `mascara-codigo` (maiúsculas, só A-Z, 0-9 e hífen: SKU e tamanho) e `mascara-telefone` (`+55 (47) 99999-9999`; model só dígitos ou `null`) e `mascara-cep` (`00000-000`; model só os 8 dígitos em texto, zeros à esquerda mantidos, ou `null`). Tamanhos, cores e modelagens vêm da API.
- `csrf.service.js`: `CsrfService` (busca o token só na primeira escrita, para quem só navega não ganhar sessão, e guarda) e `CsrfInterceptor` (anexa `X-Token-Csrf` em toda escrita do `$http` e, se o servidor recusar o token, renova e repete uma vez). Formulário nativo usa `<app-campo-csrf>`. Nenhum serviço ou componente trata o token por conta própria.
- `api.service.js`: `ApiService` (`get`, `post`, `postArquivos`, `postCompleto` (devolve `{data, meta}`, usado na cotação do frete)), devolve só o `data` das respostas `{data}`, no 401 manda para `/admin/login` só nas telas de `/admin` (na loja pública a falha segue para quem chamou mostrar o toast) e monta a mensagem de erro (`mensagemErro`). Nenhum serviço usa `$http` direto.
- Serviços em `public/services/`: `CatalogoService` (vitrine: produtos publicados, filtros, estoque por cor/tamanho), `ProdutoService` (listar, cadastrar, alterar), `EstoqueService` (variações, movimentar, situação e busca, ordenação e paginação das tabelas: `filtrar`, `ordenar`, `alternarOrdem`, `paginar`), `AtributoService` (tamanhos, cores e modelagens), `PainelService` (usuário atual, alterar nome e senha, sair, resumo, alertas, recentes), `FreteService` (`cotar(cep)` → `{opcoes, aviso}`, transportadoras do painel: `listarTransportadoras`, `salvarTransportadora`, `removerTransportadora`; `rotuloTipo`, `rotuloPrazo`, `formatarCep`, `somar` em centavos), `ClienteService` (`atual` (401 sem login, sem criar sessão), `reenviarVerificacao`, `primeiroNome`, `voltarAtual` (caminho para o `?voltar=` do "Entrar")), `CarrinhoService` (listar, adicionar, alterar, remover: toda chamada devolve a lista atualizada; `contar` (unidades, para o ícone da navbar) e `somar(itens, campo)` (só exibição, em centavos, sem os itens indisponíveis: `subtotal`, `subtotalNormal`, `economia`)).
- Loja pública e carrinho: o modal do produto (`<app-produto-modal>`) tem o botão "Adicionar ao carrinho" (1 unidade; a quantidade se ajusta no carrinho) e emite `onAdicionar({idVariacao, quantidade})`; o `<app-catalogo>` envia e avisa pelo toast. Sem cor e tamanho escolhidos nada é enviado (toast de erro); se a personalização do modal esconder cor ou tamanho, o botão só avisa para falar pelo WhatsApp. A `<app-navbar>` mostra o ícone `bi-bag` com as unidades (`carrinho="..."`; `sem-busca="true"` esconde a busca) e leva a `/carrinho`. Antes do carrinho fica a conta do cliente, que a própria navbar descobre por `ClienteService.atual()`: deslogado, "Entrar" (`bi-person`, só o ícone no celular) para `/conta/entrar?voltar=<página atual>`; logado, o primeiro nome com um menu (nome, e-mail e "Sair", um POST nativo para `/conta/sair` com `<app-campo-csrf>`); com o e-mail não confirmado, um ponto laranja no botão e, no menu, o aviso com "Reenviar e-mail" (o resultado sai por `on-aviso` no toast do container). A tela `/carrinho` (`view_carrinho.php`, `<app-carrinho>`) lista os itens com −/+ (limitados ao `estoque`), subtotal, excluir com `<app-modal-confirm>`; item em promoção mostra o preço normal riscado e "Você economiza R$ X"; o resumo tem "Subtotal sem desconto" e "Descontos" (só com desconto), "Subtotal", "Frete" ("A calcular" até escolher) e o total; o frete é calculado pelo CEP (`mascara-cep`, botão "Calcular" com `bi-truck`, "Calculando…", link "Não sei meu CEP" para a busca dos Correios; o CEP fica lembrado no `localStorage`, com try/catch), com as opções em radio (transportadora · serviço, "até N dias úteis", valor ou "Grátis"; a retirada com endereço e horário); a escolha soma ao total em centavos e fica só na tela; alterar ou excluir item limpa a cotação e pede para calcular de novo; falha da API vem por toast, mantendo a retirada; "Continuar comprando" e "Finalizar compra" desabilitado ("Em breve") até o checkout.
- Componentes: view/container guarda o estado e repassa dados por bindings `<` e eventos `&` (`onXxx`); componentes filhos são apresentacionais. Estado de objetos/listas é sempre substituído por um novo (nunca mutado no lugar) para disparar `$onChanges`.
- **Toast é o padrão de retorno ao usuário em todo o sistema** (regra fixa: aplique sempre, sem esperar pedido):
  - Toda ação ou evento que precise de retorno ao usuário (sucesso ao salvar/remover, erro de API ou rede, arquivo recusado, recurso indisponível, aviso vindo da query string) usa o `<app-toast notificacao="{tipo, texto}">`, com só dois tipos: `sucesso` (verde) e `erro` (vermelho: falha, regra violada, 422/409, sessão expirada, login incorreto, arquivo recusado). Não existem `alerta` nem `info`; tipo desconhecido vira `erro`. O toast é fino e delicado: 25% da largura da tela (mínimo de 280px), letra pequena e pouco espaçamento e fica 8 segundos na tela. Objeto novo reabre o toast; `elevado="true"` sobe o toast acima do botão do WhatsApp (catálogo).
  - Cada tela tem um só `<app-toast>`, no container (`<app-painel>`, `<app-catalogo>`, `<app-carrinho>`, `<app-conta>`, `<app-login>`), que expõe `avisar(texto, tipo)`. Componentes filhos não têm toast próprio: emitem `onAviso({tipo, texto})` e o container exibe.
  - Não use `alert()`, `.alert`/caixa de mensagem no formulário nem mensagem que some sem aviso. Ficam inline só as dicas de campo (ex.: "As senhas não conferem" abaixo da confirmação) e textos fixos de ajuda.
- **Botões de ação: mesmo ícone e mesmo texto em todo o site** (regra fixa: aplique sempre, sem esperar pedido):
  - Adicionar: `<i class="bi bi-plus-lg me-2"></i>Adicionar`, só "Adicionar", sem complemento (nada de "Adicionar produto" ou "Cadastrar produto"). Única exceção, só na loja pública: o botão de compra do modal do produto é `<i class="bi bi-bag-plus me-2"></i>Adicionar ao carrinho` (`btn-accent`), com "Adicionando…" enquanto envia.
  - Editar: ícone `bi-pencil`, `title="Editar"` e `aria-label="Editar <item>"`. A tela sempre envia o id do registro aberto pelo lápis (ver "Edição altera o registro existente").
  - Excluir: ícone `bi-trash`, `title="Excluir"` e `aria-label="Excluir <item>"`; o toast diz "excluído(a)". Toda exclusão pede confirmação no `<app-modal-confirm>` (um só, no container: o filho emite `onExcluir`, o container monta `{titulo, mensagem, detalhe, executar()}` e abre o modal; no sucesso fecha e recarrega, no erro o modal fica aberto e o toast avisa). Nunca `confirm()` do navegador.
  - Salvar (conclui um formulário, inclusive cadastro e movimentação): `<i class="bi bi-check-lg me-2"></i>Salvar`, e "Salvando…" enquanto grava. Na edição em linha, só o ícone `bi-check-lg` com `title="Salvar"`.
  - Cancelar: botão "Cancelar" (`btn-outline-soft`) no formulário; ícone `bi-x-lg` na edição em linha.
  - Fechar: modal sem nada a enviar (o CRUD acontece item a item lá dentro) tem só "Fechar" (`btn-outline-soft`).
  - Gerenciar: engrenagem `bi-gear` pequena no canto do card (`card-acao`) abre o modal de CRUD daquele card.
  - Botão principal `btn-accent` (laranja); secundário `btn-outline-soft` (cores no `base.css`, tamanho do painel no `painel.css`).
- Tabelas do painel (produtos, estoque): busca por nome (`<app-filtro-tabela>`, sem filtro de situação), todas as colunas de dados ordenáveis pelo cabeçalho (clique alterna crescente/decrescente, `aria-sort` no `th`) e `<app-paginacao compacta="true">` com `PAINEL_CONFIG.porPagina`. Os totais ficam só nos cards da Visão geral, não se repetem nas seções.
- Painel: "Transportadoras" (`<app-secao-transportadoras>`, no menu depois de "Opções de produto") tem a tabela (nome com CEP de origem ou endereço, tipo, situação, dias de separação; busca, ordenação, paginação, lápis e lixeira com confirmação no container; a retirada não tem lixeira) e o modal de Adicionar/Editar (tipo, nome, dias de separação com `mascara-inteiro`, "Ativa no carrinho"; Melhor Envio/manual: CEP de origem com `mascara-cep` e serviços aceitos; retirada: endereço e horário). O modal do produto tem a seção "Peso e medidas para o frete" (peso em gramas e medidas em cm, `mascara-inteiro`).
- Painel: "Opções de produto" mostra um card por tipo (tamanhos, modelagens, cores), dois por linha (`col-md-6`), cada um com o seu modal (`<app-modal-atributos tipo="...">`). "Minha conta" é um modal (`<app-secao-conta>`) aberto pelo avatar da topbar e da sidebar.
- **Modais com tamanho fixo** (regra fixa: aplique sempre, sem esperar pedido): o modal não cresce nem encolhe conforme o conteúdo (trocar imagem, selecionar cor/tamanho, incluir item, aviso de campo). A altura vem do CSS do componente (`height`, não `min-height`/`max-height` variando com o conteúdo), imagens usam altura fixa com `object-fit: cover` e o excesso rola por dentro do modal. Aviso que aparece e some num campo reserva o espaço (`invisible`) em vez de entrar com `ng-if`.
- **Campo de busca: um só padrão em todo o site** (regra fixa: aplique sempre, sem esperar pedido): pílula com a lupa à esquerda, classes `.campo-busca` (wrapper com `<i class="bi bi-search" aria-hidden="true">`) e `.campo-busca-input` no `<input type="search" class="form-control">`, definidas no `base.css`. É o campo do topo do catálogo (`<app-navbar>`) e das tabelas do painel (`<app-filtro-tabela>`). Placeholder sempre "Pesquisar" e `aria-label` descrevendo a busca. Não crie outro estilo de busca (input-group, campo sem lupa) nem repita esse CSS em componentes.
- Campos com máscara são texto, não `type="number"`: dinheiro `<input inputmode="numeric" mascara-moeda>`, quantidade `<input inputmode="numeric" mascara-inteiro>`, código (SKU, tamanho) `<input mascara-codigo>`. Mínimos que o HTML não confere mais (ex.: quantidade ≥ 1) são checados no envio e avisados por toast. Campos `type="number"` que restarem ficam sem as setas (`base.css`).
- Cabeçalho de cada `.js` de componente documenta a tag e os bindings em 1–3 linhas.
- Fundos: `--bg` (página e corpo dos modais) e `--surface` (cards, menus, barra lateral, topo/rodapé dos modais e campos; o Bootstrap usa a mesma via `--bs-body-bg`) vêm de Personalizar site; nunca use `#fff` fixo como fundo, use `var(--surface)`. As duas cores do banner também podem seguir a cor principal.
- Cores e raio em variáveis CSS de `public/styles/base.css` (`--orange`/`--orange-d` (cor principal: botões, hover, foco), `--pink`, `--gradient` (degradê laranja → rosa dos blocos de destaque), `--ink`, `--muted`, `--radius`...; o verde `--mint`/`--mint-d` fica só no status "Disponível" e nos descontos do carrinho). Use as variáveis, não valores soltos.
- **Fonte e tamanho do texto seguem a loja** (regra fixa: aplique sempre, sem esperar pedido): a fonte vem de `--fonte` (herdada do `body`; não declare `font-family` em componente) e o tamanho base vai no `html` (Personalizar site). Todo `font-size` é em `rem` (px ÷ 16), nunca em `px`, inclusive o que é montado em JS (`BannerService.rem`); assim o painel, o banner e o catálogo acompanham o tamanho escolhido.
- Login, recuperação e redefinição de senha: formulários HTML com `action` e POST nativo para o PHP (Angular não intercepta). As três telas usam `view_login.php`; o `<app-login>` escolhe `<app-login-form>`, `<app-recuperar-senha>` ou `<app-redefinir-senha>` pelo caminho e monta o aviso pela query string, exibido no `<app-toast>`.
- Conta do cliente na loja: as telas `/conta/entrar`, `/conta/cadastro`, `/conta/verificar`, `/conta/recuperar-senha` e `/conta/redefinir-senha` usam `view_conta.php` (navbar e rodapé da loja, cartão central); o `<app-conta>` escolhe `<app-conta-entrar>`, `<app-conta-cadastro>`, `<app-conta-verificar>`, `<app-recuperar-senha area="conta">` ou `<app-redefinir-senha area="conta">` pelo caminho, repassa o `?voltar=` aos formulários e monta o aviso da query string no toast. Todos são POST nativo com `<app-campo-csrf>` e reaproveitam o visual do `login-form.css`. O cadastro tem a dica "As senhas não conferem" com espaço reservado e o botão desabilitado até as senhas baterem. A confirmação mostra o botão "Confirmar e-mail" (com `?token=`), o sucesso, ou o link inválido com "Reenviar e-mail" (cliente logado) ou "Entrar para pedir um novo link". Sem `area`, `<app-recuperar-senha>` e `<app-redefinir-senha>` continuam com as rotas do painel.

## Padrão de código

- Código limpo, direto, sem enfeites. Comentários curtos: no máximo 1 ou 2 linhas, só quando o "porquê" não é óbvio. Sem blocos de comentário longos, sem comentar o óbvio.
- PHP:
  - Indentação de 4 espaços, chave de abertura na mesma linha, linha em branco após `{` de classe e antes do `}` final.
  - Cabeçalho de classe com docblock curto: descrição, `@author Walter Felipe Bachmann`, `@since dd/mm/aaaa`.
  - Docblock de método só com a explicação simples de como funciona (1 ou 2 linhas). Sem `@param`, `@return` ou `@throws`.
  - Identificadores e mensagens em português.
  - Variáveis sem prefixo de tipo: `$model`, `$cores`, `$usuario`, `$query`. Nada de `$oModel`, `$aCores`, `$sSql`, `$iTotal`.
  - Sem tipagem: não declare tipo de parâmetro nem de retorno nos métodos (`public function getModelsBySql($sql, $parametros = [])`, sem `string`, `array`, `: void`). Propriedades também sem tipo.
  - Classes `PascalCase`, métodos/variáveis `camelCase`, constantes `UPPER_SNAKE`, arquivos `snake_case`.
  - Sempre aspas duplas `"` nas strings PHP. `use` no topo para toda classe de outro namespace.
  - Sempre `if () { }` completo, com abre e fecha chaves, mesmo para uma única linha. Nunca `if` sem chaves.
  - Nunca if ternário (`$a ? $b : $c`). Use `if () { } else { }`. Errado: `return $linha !== null ? $this->montarModel($linha) : null;`. Certo: `if ($linha !== null) { return $this->montarModel($linha); } return null;`.
  - Nunca encadear sobre `new` (`(new Query())->fetch(...)`). Crie a variável e depois chame: `$query = new Query(); $query->fetch(...);`.
  - Sempre `PDO` com parâmetros nomeados. Retornos consistentes (model, array de models, `null` ou `bool`).
- JavaScript (AngularJS):
  - IIFE com `'use strict'`, `angular.module(...).component(...)`, controller como `class` com `static get $inject()` explícito, métodos da classe e arrow functions; `this` direto, sem `var ctrl`.
  - Aspas simples, 2 espaços, nomes em português (`filtrar`, `abrirProduto`, `estoqueTotal`).
  - Sem jQuery. Sem build step.
- HTML/CSS: Bootstrap 5 para layout e utilitários; CSS próprio só do que o Bootstrap não cobre, um arquivo por componente, com o seletor raiz do componente (`app-catalogo { display: block; }`).
- Textos de interface em pt-BR.

## Segurança (prioridade em todo código)

- Segurança vem antes de praticidade, principalmente nas rotas de administrador e na manipulação do banco de dados.
- Nada que vem do frontend (`$_GET`, `$_POST`, corpo JSON, cabeçalhos, cookies, upload) vai direto para SQL ou banco. Todo dado de entrada deve ser sanitizado e convertido (cast) para o tipo esperado (`(int)`, `(float)`, `trim`, `filter_var`...) e depois validado com `Utils\Validate`.
- SQL sempre com prepared statement e parâmetros nomeados. Nomes de tabela/coluna nunca vêm da entrada do usuário; se precisarem variar, valide contra uma lista fixa.
- Toda rota `/admin/*` e toda rota que escreve no banco exige sessão válida e tipo de usuário adequado (`isAdmin()`), verificado no servidor, nunca só no Angular.
- Senhas com `password_hash`/`password_verify`. Nunca devolver senha, hash ou dados sensíveis nas respostas. Escapar saída exibida em HTML. Uploads: validar tipo real, tamanho e gerar nome de arquivo próprio.
- Mensagens de erro ao usuário genéricas; detalhes técnicos vão para o log.

## Orientação a objetos (estilo Spring Boot)

- O projeto é fundamentalmente orientado a objetos e segue um padrão semelhante ao Spring Boot: Controller (recebe, aplica as regras que envolvem várias tabelas e responde) → Persistência (Repository) → Model (Entity, que também define o próprio JSON). Não use camadas Service nem DTO.
- Evite ao máximo arrays. Use array SOMENTE para (1) guardar listas de objetos ou (2) mapas recuperáveis facilmente pela chave.
- NUNCA use array para representar um objeto (nada de `['nome' => $nome, 'email' => $email]` como se fosse um registro) nem para retornar dados ao frontend. Crie uma classe com propriedades, getters e setters e retorne o objeto.
- Resposta da API: objeto de resposta serializado em JSON pelo `HttpResponse`, nunca array montado na mão (ex.: `toJson(['success' => ...])` deve virar um objeto de resposta).
- Linhas do banco viram models (`montarModel`), nunca ficam circulando como array associativo fora da persistência/`Query`.
- Parâmetros de SQL (`[":id" => $id]`) são a exceção aceitável por exigência do PDO; mesmo assim não os repasse entre camadas.
- Responsabilidade única: cada classe cuida de uma coisa. Regra simples do domínio fica no model, a orquestração (transação, várias tabelas, upload) fica no controller, e a persistência só acessa dados.

## Reuso e organização

- Antes de criar uma classe ou método, procure se já existe algo parecido em `utils/`, `persistencia/` ou nas classes vizinhas e reutilize.
- Todo método novo deve ir para a classe a que pertence, mesmo que a necessidade tenha surgido em outro lugar. Ex.: um método que manipula a data da semana vai para `DateUtils`, não para o controller; uma consulta de usuário vai para `PersistenciaUsuario`.
- Se um método existente ficaria melhor em outra classe, avise antes de mover.
- Classes em `utils/` podem ser criadas sob demanda, sem pedir autorização. Qualquer outra estrutura nova (camada, pasta, namespace, classe base, script) só com autorização do usuário.

## Direção do projeto

O projeto está em construção e será finalizado aos poucos; problemas existentes são corrigidos conforme avançamos, não de uma vez.

1. Corrigir o roteador e o autoloader (namespaces) e padronizar tudo em `Controller\`, `Model\`, `Persistencia\`, `Utils\`.
2. ~~Roteador, autoloader, `ControllerPadrao`, `Sessao`, `Criptografia`~~ (feito).
3. ~~Schema completo~~ (feito).
4. ~~Models, persistências e controllers da API~~ (feito). Pendentes: edição de variações de um produto existente, histórico de movimentações por variação, gestão de usuários (listar, desativar).
5. ~~Trocar os dados fixos dos serviços Angular por `$http` nas rotas da API~~ (feito).
6. ~~Proteger `/admin/*` e as rotas de escrita por sessão e tipo de usuário~~ (feito no `ControllerRoute`).

Decisões da venda (08/11/2026): compra só com conta de cliente (tabela `usuario`, `TIPO_CLIENTE`) e e-mail verificado; PIX com confirmação manual; reserva de estoque de 2 h; pedido exige nome, e-mail, telefone, endereço e CPF (CPF nunca vai para o log).

## Regras de trabalho

- Responda em pt-BR. Código, nomes de arquivos e comandos ficam como estão.
- Nunca faça commit (nem push). Os commits são sempre do usuário.
- A mensagem de commit sugerida deve ter de 5 a 8 palavras, somente.
- Siga os padrões acima; não introduza framework, Composer, jQuery ou build step sem pedido explícito.
- Não crie comentários longos nem documentação extra não pedida.
- Antes de mexer em uma camada, leia os arquivos vizinhos para manter o mesmo estilo.
