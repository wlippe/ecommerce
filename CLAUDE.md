# Veste — E-commerce de camisetas (loja_luci)

Catálogo público de camisetas (modelos, cores, tamanhos, estoque) + painel administrativo. Autor: Walter Felipe Bachmann.

## Stack

- Back-end: PHP puro, sem frameworks e sem Composer. MVC + camada de persistência própria. PDO + MySQL.
- Front-end: AngularJS 1.8.3 (CDN, componentes `.component`), Bootstrap 5.3.3 + Bootstrap Icons (CDN).
- Servidor: Apache com `.htaccess` (reescreve tudo que não é arquivo/diretório para `index.php?url=...`).
- Banco: schema `loja_luci` (script em `.sql`). Credenciais em `config.php` (constantes `DB_*`, `DIR_ROOT`), bloqueado via `.htaccess`.

## Fluxo de uma requisição

`index.php` → `autoloader.php` → `config.php` → `web.php` (declara rotas e chama `process()`).

- `web.php` usa `Controller\ControllerRoute`: `view($rota, $arquivo)`, `get(...)`, `post(...)`, `fallback($view)`, `process()`.
- Rotas de view fazem `include_once` do HTML em `view/` (`/`, `/admin/dashboard`, `/admin/login`, fallback 404).
- Rotas `get`/`post` instanciam `Controller\ControllerXxx` e chamam o método informado.
- `Utils\Route` é o modelo de uma rota (tipo GET/POST/VIEW, view, controller, método).

## Estrutura de pastas e nomenclatura

| Pasta | Conteúdo | Arquivo → Classe |
|---|---|---|
| `controller/` | Controladores, namespace `Controller` | `controller_produto.php` → `ControllerProduto` |
| `model/` | Modelos (POJO com getters/setters), namespace `Model` | `model_cor.php` → `ModelCor` |
| `persistencia/` | Acesso ao banco, namespace `Persistencia` | `persistencia_cor.php` → `PersistenciaCor` |
| `utils/` | Utilitários, namespace `Utils` | `date_utils.php` → `DateUtils` |
| `view/` | Páginas HTML que montam o `<app-...>` raiz | `view_catalogo.html` |
| `public/js/` | Módulos raiz, serviços e core Angular | `painel.app.js`, `admin.service.js` |
| `public/css/` | Base compartilhada (`estilo.css`) e painel (`admin.css`) | |
| `public/components/<nome>/` | Um componente Angular: `.html` + `.js` + `.css` | `modal-produto/modal-produto.{html,js,css}` |
| `public/img/produto/` | Imagens enviadas (ignorada no git) | |

Autoloader (`autoloader.php`): namespace e classe viram snake_case em minúsculas e mapeiam direto para o caminho do arquivo. `Persistencia\PersistenciaCor` → `persistencia/persistencia_cor.php`. Novo arquivo/classe precisa respeitar isso, senão não carrega.

## Back-end: como funciona

### Model
Classe com propriedades `private`, getters e setters (setters retornam `$this`). Constantes de domínio dentro do model (ex.: `ModelUsuario::TIPO_ADMIN`). Métodos de regra simples ficam no model (`isAdmin()`).

### Persistência
- `Persistencia` (interface) exige `getModelClass()`, `getTable()`, `setRelacionamento()`.
- `PersistenciaPadrao` (abstract) faz o CRUD genérico a partir do mapeamento de colunas: `insere`, `altera`, `delete`, `getAllModels`, `getModelsBySql`, `getModelByColumnValue` (protected).
- Cada persistência concreta só declara o mapeamento:

```php
public function setRelacionamento() {
    $this->addColuna("id")->primaryKey()->autoIncrement();
    $this->addColuna("nome")->notNull();
}
```

`addColuna($nomeBanco, $nomeModel = null)`: o segundo parâmetro é o nome da propriedade no model quando difere da coluna. `getGetter`/`getSetter` derivam `getXxx`/`setXxx` do nome do model.

- Consultas específicas viram métodos da própria persistência, sempre com SQL parametrizado (`:param`) via `Utils\Query` (`fetch`, `fetchAll`, `executeSql`, `executeInsert`). Nunca concatene valores no SQL.
- `Utils\Conexao::get()` devolve o PDO (fetch assoc, exceptions, prepares reais). Erros de conexão/SQL vão para log.

### Controller
Métodos públicos sem parâmetro, que leem a entrada (`getParametro`), validam com `Utils\Validate` e respondem JSON. Fluxo: validar → montar model → persistir → responder. A senha é gravada com hash (`Criptografia`), nunca em texto puro.

### Utils
`Validate` (encadeável: `required`, `email`, `min`, `max`, `password`), `Query`, `Conexao`, `Coluna`, `Route`, `DateUtils`, `StringBuilder`, `HttpRequest`/`HttpResponse`/`HttpStatus` (resposta JSON padronizada `{data, meta}` ou `{error:{code,message,details}}`).

### Banco de dados
Tabelas atuais em `.sql`: `modelo(id, nome)`, `tamanho(id, nome)`, `cor(id, nome, hex)`. Domínio previsto: usuário (admin/cliente), produto (nome, SKU, categoria, preço, preço promocional, situação, descrição), imagens do produto, variações (produto × cor × tamanho com quantidade de estoque).

## Front-end: como funciona

- Cada `view/*.html` carrega CDNs, o CSS de cada componente, os JS dos componentes e o módulo raiz, e declara um único elemento raiz (`<app-catalogo>`, `<app-painel>`, `<app-login>`, `<app-erro-pagina>`).
- Módulos raiz em `public/js/*.app.js` apenas listam dependências. Todos os módulos usam o prefixo `luci.` (`luci.core`, `luci.navbar`, `luci.modal-produto`).
- `core.module.js`: constante `CATALOGO_CONFIG` (tamanhos, WhatsApp, itens por página, imagem de fallback), filtro `brl`, diretiva `img-fallback`.
- Serviços (`produtos.service.js`, `admin.service.js`) concentram regras de estoque, filtro e listagem. Hoje devolvem dados de exemplo; a troca pela API PHP é via `$http`.
- Componentes: view/container guarda o estado e repassa dados por bindings `<` e eventos `&` (`onXxx`); componentes filhos são apresentacionais. Estado de objetos/listas é sempre substituído por um novo (nunca mutado no lugar) para disparar `$onChanges`.
- Cabeçalho de cada `.js` de componente documenta a tag e os bindings em 1–3 linhas.
- Cores e raio em variáveis CSS de `estilo.css` (`--lilac`, `--mint`, `--peach`, `--ink`, `--muted`, `--radius`...). Use as variáveis, não valores soltos.
- Login: formulário HTML com `action` e POST nativo para o PHP (Angular não intercepta).

## Padrão de código

- Código limpo, direto, sem enfeites. Comentários curtos: no máximo 1 ou 2 linhas, só quando o "porquê" não é óbvio. Sem blocos de comentário longos, sem comentar o óbvio.
- PHP:
  - Indentação de 4 espaços, chave de abertura na mesma linha, linha em branco após `{` de classe e antes do `}` final.
  - Cabeçalho de classe com docblock curto: descrição, `@author Walter Felipe Bachmann`, `@since dd/mm/aaaa`.
  - Docblock de método só quando agrega, em uma linha.
  - Identificadores e mensagens em português. Variáveis com prefixo de tipo quando for objeto/array/string de apoio (`$oModelUsuario`, `$aUsuarios`, `$sFileAdress`) e nome curto sem prefixo para parâmetros simples (`$id`, `$email`).
  - Classes `PascalCase`, métodos/variáveis `camelCase`, constantes `UPPER_SNAKE`, arquivos `snake_case`.
  - Aspas duplas em strings PHP. `use` no topo para toda classe de outro namespace.
  - Sempre `PDO` com parâmetros nomeados. Retornos consistentes (model, array de models, `null` ou `bool`).
- JavaScript (AngularJS):
  - IIFE com `'use strict'`, `angular.module(...).component(...)`, controller com `$inject` explícito, `var ctrl = this;`.
  - Aspas simples, 2 espaços, nomes em português (`filtrar`, `abrirProduto`, `estoqueTotal`).
  - Sem jQuery. Sem build step.
- HTML/CSS: Bootstrap 5 para layout e utilitários; CSS próprio só do que o Bootstrap não cobre, um arquivo por componente, com o seletor raiz do componente (`app-catalogo { display: block; }`).
- Textos de interface em pt-BR.

## Direção do projeto

O projeto está em construção e será finalizado aos poucos; problemas existentes são corrigidos conforme avançamos, não de uma vez.

1. Corrigir o roteador e o autoloader (namespaces) e padronizar tudo em `Controller\`, `Model\`, `Persistencia\`, `Utils\`.
2. Criar `ControllerPadrao` (leitura de parâmetros, resposta JSON via `HttpResponse`), `Sessao` e `Criptografia` (`password_hash`/`password_verify`) em `utils/`.
3. Fechar o schema (`.sql`): usuario, produto, produto_imagem, produto_variacao (produto, cor, tamanho, quantidade) reaproveitando `modelo`, `tamanho`, `cor`.
4. Um model + persistência + controller por entidade, registrando as rotas `get`/`post` em `web.php` (ex.: `/api/produtos`).
5. Trocar os dados fixos dos serviços Angular por `$http` nas rotas da API, mantendo a mesma forma de dados que os componentes já consomem.
6. Proteger `/admin/*` e as rotas de escrita por sessão e tipo de usuário (`ModelUsuario::isAdmin()`).

## Regras de trabalho

- Responda em pt-BR. Código, nomes de arquivos e comandos ficam como estão.
- Nunca faça commit (nem push). Os commits são sempre do usuário.
- Siga os padrões acima; não introduza framework, Composer, jQuery ou build step sem pedido explícito.
- Não crie comentários longos nem documentação extra não pedida.
- Antes de mexer em uma camada, leia os arquivos vizinhos para manter o mesmo estilo.
