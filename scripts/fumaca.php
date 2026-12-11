<?php

/**
 * Roteiro de fumaça: percorre telas e API pelo servidor já em execução (php -S localhost:8080 index.php), sem escrever no banco.
 * Uso: php scripts/fumaca.php [url_base]. Saída 0 se tudo passou, 1 se algo falhou, 2 se o servidor não responde.
 * Modo matriz (F03, ESCREVE no banco local): php scripts/fumaca.php <url_base> --matriz <email_dono> <senha_dono> <email_cliente> <senha_cliente>
 * desliga cada funcionalidade, confere as rotas dela e a compra ponta a ponta (pedido criado, confirmado e cancelado) e religa tudo.
 * @author Walter Felipe Bachmann
 * @since 28/11/2026
 */

if (PHP_SAPI !== "cli") {
    exit;
}

/**
 * Resposta HTTP lida pelo roteiro.
 */
class RespostaFumaca {

    public $status = 0;
    public $cabecalhos = [];
    public $corpo = "";

}

/**
 * Uma verificação do roteiro: o que pedir e o que esperar.
 */
class CasoFumaca {

    public $metodo = "GET";
    public $rota = "";
    public $corpo = null;
    public $status = [200];
    // html, json, lista (json com "data" lista), objeto (json com "data"), erro (json com "error") ou vazio para não conferir
    public $formato = "";
    public $cabecalho = "";
    public $localizacao = "";
    public $naoContem = "";
    public $contem = "";
    public $cabecalhosSeguranca = false;

    public static function criar($metodo, $rota, $status, $formato) {
        $caso = new CasoFumaca();
        $caso->metodo = $metodo;
        $caso->rota = $rota;
        $caso->status = $status;
        $caso->formato = $formato;
        return $caso;
    }

}

/**
 * Faz a chamada HTTP sem seguir redirecionamento e sem guardar cookie.
 */
function chamar($base, $caso) {
    $resposta = new RespostaFumaca();
    $curl = curl_init($base . $caso->rota);
    $cabecalhosEnvio = ["Accept: text/html,application/json"];
    if ($caso->rota !== "" && strpos($caso->rota, "/api") === 0) {
        $cabecalhosEnvio = ["Accept: application/json"];
    }
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($curl, CURLOPT_TIMEOUT, 20);
    curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $caso->metodo);
    if ($caso->corpo !== null) {
        $cabecalhosEnvio[] = "Content-Type: application/json";
        curl_setopt($curl, CURLOPT_POSTFIELDS, $caso->corpo);
    }
    curl_setopt($curl, CURLOPT_HTTPHEADER, $cabecalhosEnvio);
    curl_setopt($curl, CURLOPT_HEADERFUNCTION, function ($curl, $linha) use ($resposta) {
        $partes = explode(":", $linha, 2);
        if (count($partes) === 2) {
            $resposta->cabecalhos[strtolower(trim($partes[0]))] = trim($partes[1]);
        }
        return strlen($linha);
    });
    $corpo = curl_exec($curl);
    $resposta->status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if ($corpo !== false) {
        $resposta->corpo = $corpo;
    }
    curl_close($curl);
    return $resposta;
}

/**
 * Confere a resposta contra o caso e devolve a lista de problemas (vazia se passou).
 */
function conferir($caso, $resposta) {
    $problemas = [];
    if (!in_array($resposta->status, $caso->status, true)) {
        $problemas[] = "status " . $resposta->status;
    }
    if ($caso->formato === "html") {
        $inicio = strtolower(substr(ltrim($resposta->corpo), 0, 15));
        if (strpos($inicio, "<!doctype html") !== 0 && strpos($inicio, "<html") !== 0) {
            $problemas[] = "corpo não é HTML";
        }
    }
    if ($caso->formato !== "" && $caso->formato !== "html") {
        $json = json_decode($resposta->corpo);
        if ($json === null || !is_object($json)) {
            $problemas[] = "corpo não é JSON";
        } else if ($caso->formato === "erro" && !isset($json->error)) {
            $problemas[] = "JSON sem \"error\"";
        } else if ($caso->formato === "objeto" && !property_exists($json, "data")) {
            $problemas[] = "JSON sem \"data\"";
        } else if ($caso->formato === "lista" && (!property_exists($json, "data") || !is_array($json->data))) {
            $problemas[] = "\"data\" não é lista";
        }
    }
    if ($caso->cabecalho !== "" && !isset($resposta->cabecalhos[$caso->cabecalho])) {
        $problemas[] = "sem o cabeçalho " . $caso->cabecalho;
    }
    if ($caso->localizacao !== "") {
        $local = "";
        if (isset($resposta->cabecalhos["location"])) {
            $local = $resposta->cabecalhos["location"];
        }
        if (strpos($local, $caso->localizacao) !== 0) {
            $problemas[] = "Location \"" . $local . "\"";
        }
    }
    if ($caso->naoContem !== "" && strpos($resposta->corpo, $caso->naoContem) !== false) {
        $problemas[] = "devolveu o conteúdo do arquivo";
    }
    if ($caso->contem !== "" && strpos($resposta->corpo, $caso->contem) === false) {
        $problemas[] = "não traz \"" . $caso->contem . "\"";
    }
    if ($caso->cabecalhosSeguranca) {
        $csp = "";
        if (isset($resposta->cabecalhos["content-security-policy"])) {
            $csp = $resposta->cabecalhos["content-security-policy"];
        }
        if (!isset($resposta->cabecalhos["x-content-type-options"]) || strtolower($resposta->cabecalhos["x-content-type-options"]) !== "nosniff") {
            $problemas[] = "sem X-Content-Type-Options: nosniff";
        }
        if (!isset($resposta->cabecalhos["x-frame-options"])) {
            $problemas[] = "sem X-Frame-Options";
        }
        if ($csp === "") {
            $problemas[] = "sem Content-Security-Policy";
        }
    }
    return $problemas;
}

/**
 * Descreve o esperado do caso em uma linha curta.
 */
function descreverEsperado($caso) {
    $texto = implode("/", $caso->status);
    if ($caso->formato !== "") {
        $texto .= " " . $caso->formato;
    }
    if ($caso->cabecalho !== "") {
        $texto .= " +" . $caso->cabecalho;
    }
    if ($caso->localizacao !== "") {
        $texto .= " -> " . $caso->localizacao;
    }
    return $texto;
}

/**
 * Monta a lista de casos; as páginas institucionais dependem do que GET /api/paginas devolve.
 */
function montarCasos($base) {
    $casos = [];

    // Telas públicas
    foreach (["/", "/carrinho", "/admin/login", "/admin/login/codigo", "/admin/recuperar-senha", "/admin/redefinir-senha", "/conta/entrar", "/conta/cadastro", "/conta/verificar", "/conta/recuperar-senha", "/conta/redefinir-senha"] as $rota) {
        $casos[] = CasoFumaca::criar("GET", $rota, [200], "html");
    }
    $casos[0]->cabecalhosSeguranca = true;

    // Páginas institucionais: 200 se estiverem visíveis em /api/paginas, senão 404
    $consulta = CasoFumaca::criar("GET", "/api/paginas", [200], "lista");
    $resposta = chamar($base, $consulta);
    $json = json_decode($resposta->corpo);
    $visiveis = [];
    if ($json !== null && isset($json->data) && is_array($json->data)) {
        foreach ($json->data as $pagina) {
            if (isset($pagina->slug)) {
                $visiveis[] = $pagina->slug;
            }
        }
    }
    foreach (["termos", "privacidade", "trocas", "entrega", "contato"] as $slug) {
        if (in_array($slug, $visiveis, true)) {
            $casos[] = CasoFumaca::criar("GET", "/" . $slug, [200], "html");
        } else {
            $casos[] = CasoFumaca::criar("GET", "/" . $slug, [404], "html");
        }
    }

    // Perguntas frequentes (E43): a tela só existe com pergunta ativa em /api/perguntas, senão 404
    $consultaPerguntas = chamar($base, CasoFumaca::criar("GET", "/api/perguntas", [200], "lista"));
    $jsonPerguntas = json_decode($consultaPerguntas->corpo);
    $statusPerguntas = 404;
    if ($jsonPerguntas !== null && isset($jsonPerguntas->data) && is_array($jsonPerguntas->data) && count($jsonPerguntas->data) > 0) {
        $statusPerguntas = 200;
    }
    $casos[] = CasoFumaca::criar("GET", "/perguntas", [$statusPerguntas], "html");

    // API pública
    foreach (["/api/catalogo/produtos", "/api/tamanhos", "/api/cores", "/api/modelagens", "/api/categorias", "/api/paginas", "/api/perguntas", "/api/secoes", "/api/carrinho", "/api/recebimentos"] as $rota) {
        $casos[] = CasoFumaca::criar("GET", $rota, [200], "lista");
    }
    foreach (["/api/loja", "/api/sessao/token"] as $rota) {
        $casos[] = CasoFumaca::criar("GET", $rota, [200], "objeto");
    }

    // Página do produto: um publicado do catálogo (200 com o nome no HTML), slug errado (301 para o caminho certo) e id inexistente (404)
    $consulta = CasoFumaca::criar("GET", "/api/catalogo/produtos", [200], "lista");
    $resposta = chamar($base, $consulta);
    $json = json_decode($resposta->corpo);
    $maiorId = 0;
    $publicado = null;
    if ($json !== null && isset($json->data) && is_array($json->data)) {
        foreach ($json->data as $produto) {
            if (isset($produto->id) && (int) $produto->id > $maiorId) {
                $maiorId = (int) $produto->id;
            }
            if ($publicado === null && isset($produto->caminho, $produto->nome)) {
                $publicado = $produto;
            }
        }
    }
    if ($publicado !== null) {
        $caso = CasoFumaca::criar("GET", $publicado->caminho, [200], "html");
        $caso->contem = htmlspecialchars($publicado->nome, ENT_QUOTES, "UTF-8");
        $casos[] = $caso;
        // SEO (E38): JSON-LD do produto e canonical
        $caso = CasoFumaca::criar("GET", $publicado->caminho, [200], "html");
        $caso->contem = "application/ld+json";
        $casos[] = $caso;
        $caso = CasoFumaca::criar("GET", $publicado->caminho, [200], "html");
        $caso->contem = "<link rel=\"canonical\" href=\"";
        $casos[] = $caso;
        $caso = CasoFumaca::criar("GET", "/produto/slug-errado-" . (int) $publicado->id, [301], "");
        $caso->localizacao = $publicado->caminho;
        $casos[] = $caso;
        $casos[] = CasoFumaca::criar("GET", "/api/catalogo/produto?id=" . (int) $publicado->id, [200], "objeto");
    }
    $casos[] = CasoFumaca::criar("GET", "/produto/inexistente-" . ($maiorId + 1000), [404], "html");
    $casos[] = CasoFumaca::criar("GET", "/api/catalogo/produto?id=" . ($maiorId + 1000), [404], "erro");

    // SEO (E38): robots.txt e sitemap.xml saem do roteador
    $caso = CasoFumaca::criar("GET", "/robots.txt", [200], "");
    $caso->contem = "Disallow: /admin";
    $casos[] = $caso;
    $caso = CasoFumaca::criar("GET", "/sitemap.xml", [200], "");
    $caso->contem = "<urlset";
    $casos[] = $caso;

    // Validações sem efeito
    $casos[] = CasoFumaca::criar("GET", "/api/cep?cep=123", [422], "erro");
    $casos[] = CasoFumaca::criar("GET", "/api/rota-que-nao-existe", [404], "erro");
    $casos[] = CasoFumaca::criar("POST", "/api/catalogo/produtos", [405], "erro");

    // Proteção de rotas
    foreach (["/api/produtos", "/api/categorias/todas", "/api/pedidos/painel", "/api/auditoria", "/api/perguntas/todas", "/api/secoes/todas", "/api/usuarios/atual", "/api/pedidos", "/api/clientes/atual", "/api/clientes/exportar", "/api/incidentes", "/api/usuarios", "/api/clientes/painel", "/api/clientes/painel/detalhe?id=1", "/api/pedidos/pagamento?id=1"] as $rota) {
        $casos[] = CasoFumaca::criar("GET", $rota, [401], "erro");
    }
    // Rotas de escrita do Dono (usuários): sem login, 401 antes de qualquer conferência
    foreach (["/api/usuarios/cadastrar", "/api/usuarios/ativar", "/api/usuarios/papel"] as $rota) {
        $casos[] = CasoFumaca::criar("POST", $rota, [401], "erro");
    }
    // PIX automático do pedido (cliente): sem login, 401
    $casos[] = CasoFumaca::criar("POST", "/api/pedidos/pix", [401], "erro");
    $casos[] = CasoFumaca::criar("POST", "/api/pedidos/solicitacao", [401], "erro");
    $casos[] = CasoFumaca::criar("GET", "/api/devolucoes/foto?id=1", [401], "erro");
    $casos[] = CasoFumaca::criar("POST", "/api/pedidos/painel/estornar-devolucao", [401], "erro");
    $casos[] = CasoFumaca::criar("POST", "/api/pedidos/painel/trocar-devolucao", [401], "erro");
    // Avaliações (E54): leitura pública (produto inexistente = 404), foto sem permissão = 404, avaliar sem login e moderar sem login = 401
    $casos[] = CasoFumaca::criar("GET", "/api/avaliacoes?id_produto=999999", [404], "erro");
    $casos[] = CasoFumaca::criar("GET", "/api/avaliacoes/foto?id=999999", [404], "erro");
    $casos[] = CasoFumaca::criar("POST", "/api/avaliacoes/salvar", [401], "erro");
    foreach (["/api/avaliacoes/moderar", "/api/avaliacoes/responder"] as $rota) {
        $casos[] = CasoFumaca::criar("POST", $rota, [401], "erro");
    }
    foreach (["/api/avaliacoes/todas", "/api/avaliacoes/detalhe?id=1"] as $rota) {
        $casos[] = CasoFumaca::criar("GET", $rota, [401], "erro");
    }
    $caso = CasoFumaca::criar("GET", "/admin/dashboard", [302], "");
    $caso->localizacao = "/admin/login";
    $casos[] = $caso;
    $caso = CasoFumaca::criar("GET", "/checkout", [302], "");
    $caso->localizacao = "/conta/entrar?voltar=";
    $casos[] = $caso;
    $caso = CasoFumaca::criar("POST", "/api/carrinho/adicionar", [403], "erro");
    $caso->corpo = "{\"id_variacao\":1,\"quantidade\":1}";
    $caso->cabecalho = "x-token-csrf-invalido";
    $casos[] = $caso;
    $caso = CasoFumaca::criar("POST", "/api/frete/cotar-produto", [403], "erro");
    $caso->corpo = "{\"id_variacao\":1,\"cep\":\"01001000\"}";
    $caso->cabecalho = "x-token-csrf-invalido";
    $casos[] = $caso;

    // Arquivos que nunca podem ser entregues
    $bloqueados = [
        "/CLAUDE.md" => "# Veste",
        "/config.php" => "DB_",
        "/scripts/criar_tabelas.sql" => "CREATE TABLE",
        "/scripts/fumaca.php" => "Roteiro de fumaça",
    ];
    foreach ($bloqueados as $rota => $trecho) {
        $caso = CasoFumaca::criar("GET", $rota, [404], "html");
        $caso->naoContem = $trecho;
        $casos[] = $caso;
    }

    return $casos;
}

/**
 * Sessão HTTP com cookies (um Dono ou um cliente logado), usada só pelo modo matriz.
 */
class SessaoFumaca {

    private $base;
    private $cookies;
    private $token = "";

    public function __construct($base) {
        $this->base = $base;
        $this->cookies = tempnam(sys_get_temp_dir(), "fumaca");
    }

    public function encerrar() {
        if (is_file($this->cookies)) {
            unlink($this->cookies);
        }
    }

    /**
     * Chamada com os cookies da sessão; o corpo é um objeto/lista enviado como JSON e a escrita leva o token CSRF.
     */
    public function pedir($metodo, $rota, $dados = null) {
        if ($metodo === "POST") {
            $this->renovarToken();
        }
        $resposta = new RespostaFumaca();
        $curl = curl_init($this->base . $rota);
        $cabecalhos = ["Accept: application/json"];
        if ($dados !== null) {
            $cabecalhos[] = "Content-Type: application/json";
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($dados));
        }
        if ($metodo === "POST" && $this->token !== "") {
            $cabecalhos[] = "X-Token-Csrf: " . $this->token;
        }
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($curl, CURLOPT_TIMEOUT, 40);
        curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $metodo);
        curl_setopt($curl, CURLOPT_COOKIEFILE, $this->cookies);
        curl_setopt($curl, CURLOPT_COOKIEJAR, $this->cookies);
        curl_setopt($curl, CURLOPT_HTTPHEADER, $cabecalhos);
        curl_setopt($curl, CURLOPT_HEADERFUNCTION, function ($curl, $linha) use ($resposta) {
            $partes = explode(":", $linha, 2);
            if (count($partes) === 2) {
                $resposta->cabecalhos[strtolower(trim($partes[0]))] = trim($partes[1]);
            }
            return strlen($linha);
        });
        $corpo = curl_exec($curl);
        $resposta->status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($corpo !== false) {
            $resposta->corpo = $corpo;
        }
        curl_close($curl);
        return $resposta;
    }

    /**
     * Pede o token CSRF da sessão atual (o servidor o troca ao longo da sessão, então toda escrita pega o token de novo).
     */
    public function renovarToken() {
        $resposta = $this->pedir("GET", "/api/sessao/token");
        $json = json_decode($resposta->corpo);
        $this->token = "";
        if ($json !== null && isset($json->data) && is_string($json->data)) {
            $this->token = $json->data;
        }
    }

    /**
     * Entra pelo formulário nativo (POST de formulário com token_csrf); true se o redirecionamento não é de erro.
     */
    public function entrar($rota, $email, $senha) {
        $this->renovarToken();
        $curl = curl_init($this->base . $rota);
        $resposta = new RespostaFumaca();
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query(["email" => $email, "password" => $senha, "token_csrf" => $this->token]));
        curl_setopt($curl, CURLOPT_COOKIEFILE, $this->cookies);
        curl_setopt($curl, CURLOPT_COOKIEJAR, $this->cookies);
        curl_setopt($curl, CURLOPT_HEADERFUNCTION, function ($curl, $linha) use ($resposta) {
            $partes = explode(":", $linha, 2);
            if (count($partes) === 2) {
                $resposta->cabecalhos[strtolower(trim($partes[0]))] = trim($partes[1]);
            }
            return strlen($linha);
        });
        curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        $local = "";
        if (isset($resposta->cabecalhos["location"])) {
            $local = $resposta->cabecalhos["location"];
        }
        $this->renovarToken();
        return $status === 302 && strpos($local, "erro") === false && strpos($local, "/codigo") === false;
    }

    /**
     * JSON decodificado da resposta (objeto) ou null.
     */
    public static function json($resposta) {
        $json = json_decode($resposta->corpo);
        if (is_object($json)) {
            return $json;
        }
        return null;
    }

}

/**
 * Rotas de exemplo de cada funcionalidade ("MÉTODO /rota"): desligada dá 404, ligada não. Sem rota: só a meta da loja.
 */
function getRotasMatriz() {
    return [
        "categorias" => ["GET /api/categorias"],
        "home" => ["GET /api/secoes"],
        "favoritos" => ["GET /api/favoritos"],
        "avaliacoes" => ["GET /api/avaliacoes/todas"],
        "pix_manual" => [],
        "pix_automatico" => [],
        "cartao" => [],
        "melhor_envio" => ["GET /api/transportadoras/melhor-envio"],
        "retirada" => [],
        "etiqueta" => ["POST /api/pedidos/painel/etiqueta/gerar"],
        "enderecos" => ["GET /api/enderecos"],
        "cupons" => ["GET /api/cupons", "POST /api/cupons/validar"],
        "trocas" => ["POST /api/pedidos/solicitacao"],
        "clientes" => ["GET /api/clientes/painel"],
        "promocoes" => ["GET /api/promocoes"],
        "newsletter" => ["GET /api/newsletter/situacao", "GET /newsletter/confirmar"],
        "campanhas" => ["GET /api/campanhas"],
        "reposicao" => ["GET /api/avisos"],
        "atendimento" => ["GET /api/chamados"],
        "duvidas" => ["GET /api/duvidas/minhas"],
        "perguntas" => ["GET /api/perguntas", "GET /perguntas"],
        "relatorios" => ["GET /api/relatorios/vendas"],
        "incidentes" => ["GET /api/incidentes"],
        "paginas" => ["GET /termos", "GET /api/paginas"],
        "whatsapp" => [],
        "instagram" => []
    ];
}

/**
 * Chaves da meta "loja" (data-funcionalidades) da tela inicial.
 */
function lerMetaFuncionalidades($base) {
    $resposta = chamar($base, CasoFumaca::criar("GET", "/", [200], "html"));
    if (preg_match('/data-funcionalidades="([^"]*)"/', $resposta->corpo, $achou) !== 1) {
        return null;
    }
    return array_filter(explode(",", html_entity_decode($achou[1])));
}

/**
 * Status de uma rota de exemplo "MÉTODO /rota" sem login.
 */
function statusRota($base, $rotaCompleta) {
    $partes = explode(" ", $rotaCompleta, 2);
    return chamar($base, CasoFumaca::criar($partes[0], $partes[1], [200], ""))->status;
}

/**
 * Liga ou desliga uma chave como Dono; devolve a resposta.
 */
function alternarFuncionalidade($dono, $chave, $ligar) {
    $ativo = "nao";
    if ($ligar) {
        $ativo = "sim";
    }
    return $dono->pedir("POST", "/api/funcionalidades/salvar", ["chave" => $chave, "ativo" => $ativo]);
}

/**
 * Compra de ponta a ponta como cliente (carrinho, frete, pagamento, pedido) e, como Dono, confirma e cancela o pedido. Devolve
 * a lista de problemas (vazia se passou).
 */
function comprarDeTeste($base, $dono, $cliente, $variacao) {
    $problemas = [];
    $resposta = $cliente->pedir("POST", "/api/carrinho/adicionar", ["id_variacao" => $variacao, "quantidade" => 1]);
    if ($resposta->status !== 200) {
        return ["carrinho " . $resposta->status];
    }
    $cep = "01001000";
    $resposta = $cliente->pedir("POST", "/api/frete/cotar", ["cep" => $cep]);
    $json = SessaoFumaca::json($resposta);
    if ($resposta->status !== 200 || $json === null || !isset($json->data) || !is_array($json->data) || count($json->data) === 0) {
        $cliente->pedir("POST", "/api/carrinho/remover", ["id_variacao" => $variacao]);
        return ["frete " . $resposta->status . " " . substr($resposta->corpo, 0, 120)];
    }
    $frete = $json->data[0];
    $resposta = $cliente->pedir("GET", "/api/recebimentos");
    $json = SessaoFumaca::json($resposta);
    $meio = null;
    if ($json !== null && isset($json->data) && is_array($json->data)) {
        foreach ($json->data as $candidato) {
            if ($meio === null && (int) $candidato->tipo === 1) {
                $meio = $candidato;
            }
        }
        foreach ($json->data as $candidato) {
            if ($meio === null && (int) $candidato->tipo !== 3) {
                $meio = $candidato;
            }
        }
    }
    if ($meio === null) {
        $cliente->pedir("POST", "/api/carrinho/remover", ["id_variacao" => $variacao]);
        return ["sem meio de pagamento utilizável"];
    }
    $corpo = [
        "chave" => gerarUuid(), "nome" => "Cliente Teste", "email" => "cliente@teste.com.br", "telefone" => "47999999999",
        "cpf" => "52998224725", "recebimento" => (int) $meio->id, "aceite" => 1, "frete" => $frete->codigo
    ];
    if (empty($frete->retirada)) {
        $corpo["cep"] = $cep;
        $corpo["logradouro"] = "Praça da Sé";
        $corpo["numero"] = "100";
        $corpo["bairro"] = "Sé";
        $corpo["cidade"] = "São Paulo";
        $corpo["uf"] = "SP";
    }
    $resposta = $cliente->pedir("POST", "/api/pedidos/criar", $corpo);
    $json = SessaoFumaca::json($resposta);
    if ($resposta->status !== 201 || $json === null || !isset($json->data->id)) {
        $cliente->pedir("POST", "/api/carrinho/remover", ["id_variacao" => $variacao]);
        return ["criar pedido " . $resposta->status . " " . substr($resposta->corpo, 0, 200)];
    }
    $idPedido = (int) $json->data->id;
    $resposta = $dono->pedir("POST", "/api/pedidos/painel/confirmar", ["id" => $idPedido]);
    if ($resposta->status !== 200) {
        $problemas[] = "confirmar pedido " . $idPedido . " " . $resposta->status . " " . substr($resposta->corpo, 0, 120);
    }
    $resposta = $dono->pedir("POST", "/api/pedidos/painel/cancelar", ["id" => $idPedido]);
    if ($resposta->status !== 200) {
        $problemas[] = "cancelar pedido " . $idPedido . " " . $resposta->status . " " . substr($resposta->corpo, 0, 120);
    }
    return $problemas;
}

/**
 * UUID v4 para a chave de idempotência do pedido.
 */
function gerarUuid() {
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf("%s%s-%s-%s-%s-%s%s%s", str_split(bin2hex($bytes), 4));
}

/**
 * Modo matriz: devolve o código de saída (0 passou, 1 falhou).
 */
function executarMatriz($base, $emailDono, $senhaDono, $emailCliente, $senhaCliente) {
    echo "MODO MATRIZ: este roteiro ESCREVE no banco (liga/desliga funcionalidades e cria pedidos de teste, depois cancelados)." . PHP_EOL;
    $dono = new SessaoFumaca($base);
    $cliente = new SessaoFumaca($base);
    $resumo = [];
    $chaves = [];
    $falhou = false;
    try {
        if (!$dono->entrar("/admin/login", $emailDono, $senhaDono)) {
            echo "Login do Dono recusado." . PHP_EOL;
            return 1;
        }
        if (!$cliente->entrar("/conta/entrar", $emailCliente, $senhaCliente)) {
            echo "Login do cliente recusado." . PHP_EOL;
            return 1;
        }
        $lista = SessaoFumaca::json($dono->pedir("GET", "/api/funcionalidades"));
        if ($lista === null || !isset($lista->data) || !is_array($lista->data)) {
            echo "Não foi possível ler GET /api/funcionalidades." . PHP_EOL;
            return 1;
        }
        foreach ($lista->data as $item) {
            $chaves[] = $item->chave;
        }

        // Produto publicado e variação com disponível
        $produto = null;
        $variacao = 0;
        $catalogo = SessaoFumaca::json(chamar($base, CasoFumaca::criar("GET", "/api/catalogo/produtos", [200], "")));
        if ($catalogo !== null && isset($catalogo->data) && is_array($catalogo->data)) {
            foreach ($catalogo->data as $candidato) {
                if ($variacao > 0 || !isset($candidato->caminho) || !isset($candidato->cores)) {
                    continue;
                }
                foreach ($candidato->cores as $cor) {
                    foreach ((array) $cor->estoque as $tamanho => $quantidade) {
                        if ($variacao === 0 && (int) $quantidade >= 1 && isset($cor->variacoes->$tamanho)) {
                            $variacao = (int) $cor->variacoes->$tamanho;
                            $produto = $candidato;
                        }
                    }
                }
            }
        }
        if ($variacao === 0) {
            echo "Nenhuma variação com estoque disponível no catálogo." . PHP_EOL;
            return 1;
        }

        $rotas = getRotasMatriz();
        foreach ($chaves as $chave) {
            $problemas = [];
            $resposta = alternarFuncionalidade($dono, $chave, false);
            if ($resposta->status === 422) {
                $resumo[$chave] = "pulada (proteção de venda)";
                echo "PULADA $chave: proteção de venda" . PHP_EOL;
                continue;
            }
            if ($resposta->status !== 200) {
                $problemas[] = "desligar " . $resposta->status . " " . substr($resposta->corpo, 0, 120);
            } else {
                $exemplos = [];
                if (isset($rotas[$chave])) {
                    $exemplos = $rotas[$chave];
                }
                foreach ($exemplos as $exemplo) {
                    $status = statusRota($base, $exemplo);
                    if ($status !== 404) {
                        $problemas[] = "desligada: " . $exemplo . " deu " . $status . " (esperado 404)";
                    }
                }
                $meta = lerMetaFuncionalidades($base);
                if ($meta === null) {
                    $problemas[] = "meta data-funcionalidades ausente";
                } else if (in_array($chave, $meta, true)) {
                    $problemas[] = "meta ainda traz " . $chave;
                }
                foreach (["/", "/carrinho", $produto->caminho] as $tela) {
                    $status = chamar($base, CasoFumaca::criar("GET", $tela, [200], "html"))->status;
                    if ($status !== 200) {
                        $problemas[] = "desligada: " . $tela . " deu " . $status;
                    }
                }
                foreach (comprarDeTeste($base, $dono, $cliente, $variacao) as $problema) {
                    $problemas[] = "compra: " . $problema;
                }
            }
            $religou = alternarFuncionalidade($dono, $chave, true);
            if ($religou->status !== 200) {
                $problemas[] = "religar " . $religou->status;
            } else {
                $exemplos = [];
                if (isset($rotas[$chave])) {
                    $exemplos = $rotas[$chave];
                }
                foreach ($exemplos as $exemplo) {
                    $status = statusRota($base, $exemplo);
                    if ($status === 404) {
                        $problemas[] = "religada: " . $exemplo . " ainda dá 404";
                    }
                }
            }
            if (count($problemas) === 0) {
                $resumo[$chave] = "ok";
                echo "OK     $chave" . PHP_EOL;
            } else {
                $resumo[$chave] = "falha";
                $falhou = true;
                echo "FALHA  $chave" . PHP_EOL;
                foreach ($problemas as $problema) {
                    echo "         - " . $problema . PHP_EOL;
                }
            }
        }
    } finally {
        foreach ($chaves as $chave) {
            $religou = alternarFuncionalidade($dono, $chave, true);
            if ($religou->status !== 200) {
                echo "ATENÇÃO: não foi possível religar " . $chave . " (status " . $religou->status . ")" . PHP_EOL;
                $falhou = true;
            }
        }
        $dono->encerrar();
        $cliente->encerrar();
    }

    $ok = 0;
    $puladas = 0;
    $falhas = 0;
    foreach ($resumo as $situacao) {
        if ($situacao === "ok") {
            $ok++;
        } else if ($situacao === "falha") {
            $falhas++;
        } else {
            $puladas++;
        }
    }
    echo PHP_EOL . "Matriz: " . $ok . " ok, " . $falhas . " falha(s), " . $puladas . " pulada(s). Todas as funcionalidades foram religadas." . PHP_EOL;
    if ($falhou) {
        return 1;
    }
    return 0;
}

$base = "http://localhost:8080";
if (isset($argv[1]) && $argv[1] !== "" && strpos($argv[1], "--") !== 0) {
    $base = rtrim($argv[1], "/");
}
$matriz = isset($argv[2]) && $argv[2] === "--matriz";

if ($matriz) {
    $host = parse_url($base, PHP_URL_HOST);
    if ($host !== "localhost" && $host !== "127.0.0.1") {
        echo "O modo --matriz escreve no banco e só roda em localhost ou 127.0.0.1." . PHP_EOL;
        exit(1);
    }
}

$inicial = CasoFumaca::criar("GET", "/", [200], "html");
if (chamar($base, $inicial)->status === 0) {
    echo "Servidor não responde em " . $base . ". Rode: php -S localhost:8080 index.php" . PHP_EOL;
    exit(2);
}

if ($matriz) {
    if (count($argv) < 7) {
        echo "Uso: php scripts/fumaca.php <url_base> --matriz <email_dono> <senha_dono> <email_cliente> <senha_cliente>" . PHP_EOL;
        exit(1);
    }
    exit(executarMatriz($base, $argv[3], $argv[4], $argv[5], $argv[6]));
}

$total = 0;
$falhas = 0;
foreach (montarCasos($base) as $caso) {
    $resposta = chamar($base, $caso);
    $problemas = conferir($caso, $resposta);
    $total++;
    if (count($problemas) === 0) {
        echo "OK     " . $caso->metodo . " " . $caso->rota . " | esperado " . descreverEsperado($caso) . " | obtido " . $resposta->status . PHP_EOL;
    } else {
        $falhas++;
        echo "FALHA  " . $caso->metodo . " " . $caso->rota . " | esperado " . descreverEsperado($caso) . " | obtido " . implode("; ", $problemas) . PHP_EOL;
    }
}

echo PHP_EOL . ($total - $falhas) . " de " . $total . " verificações passaram, " . $falhas . " falha(s)." . PHP_EOL;
if ($falhas > 0) {
    exit(1);
}
exit(0);
