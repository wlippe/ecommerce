<?php

namespace Utils;

use JsonSerializable;
use Model\ModelCotacao;
use Model\ModelEntrega;
use Model\ModelPedido;
use Model\ModelRastreio;
use ReturnTypeWillChange;
use stdClass;

/**
 * Cotação de frete na API do Melhor Envio (POST /api/v2/me/shipment/calculate), sem SDK, com o token de acesso do
 * config.php (MELHOR_ENVIO_TOKEN; MELHOR_ENVIO_SANDBOX escolhe o ambiente). Cada item do carrinho vai como um produto
 * (medidas, peso, valor segurado e quantidade) e o próprio Melhor Envio monta os pacotes.
 * Também é o JSON da situação do token no painel (E28: {configurado, sandbox, venceEm, diasParaVencer, aviso}): o token pessoal
 * é um JWT e só o `exp` do payload é lido (sem validar assinatura); o token nunca sai nem vai para o Log. O teste de conexão
 * faz uma cotação mínima (endpoint documentado) e devolve ok, token recusado ou indisponível.
 * Etiquetas (E29): inserir no carrinho (POST /api/v2/me/cart), comprar com o saldo da carteira (shipment/checkout), gerar
 * (shipment/generate), imprimir (shipment/print, devolve a URL), cancelar (shipment/cancel) e consultar a situação
 * (shipment/tracking); o webhook é conferido pelo X-ME-Signature (HMAC-SHA256 do corpo com o segredo do aplicativo). Nada do
 * destinatário (CPF, endereço, telefone) vai para o Log: só o status e a mensagem curta da API.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class MelhorEnvio implements JsonSerializable {

    const HOST_SANDBOX = "https://sandbox.melhorenvio.com.br";
    const HOST_PRODUCAO = "https://melhorenvio.com.br";
    const CAMINHO_COTACAO = "/api/v2/me/shipment/calculate";
    const CAMINHO_CARRINHO = "/api/v2/me/cart";
    const CAMINHO_COMPRA = "/api/v2/me/shipment/checkout";
    const CAMINHO_GERACAO = "/api/v2/me/shipment/generate";
    const CAMINHO_IMPRESSAO = "/api/v2/me/shipment/print";
    const CAMINHO_CANCELAMENTO = "/api/v2/me/shipment/cancel";
    const CAMINHO_RASTREIO = "/api/v2/me/shipment/tracking";
    // Motivo do cancelamento que a documentação manda usar nas integrações.
    const MOTIVO_CANCELAMENTO = "2";
    const DESCRICAO_CANCELAMENTO = "Cancelada pela loja";
    const PAIS = "BR";
    const DDI = "55";
    // Datas de cada etapa da etiqueta na resposta do rastreio e no webhook => código do evento (ModelRastreio).
    const DATAS_EVENTO = [
        "created_at" => "created",
        "paid_at" => "released",
        "generated_at" => "generated",
        "posted_at" => "posted",
        "delivered_at" => "delivered",
        "canceled_at" => "canceled",
        "expired_at" => "expired"
    ];
    // Eventos do webhook sem data própria no corpo (usam updated_at ou a hora do recebimento).
    const EVENTOS_SEM_DATA = ["received", "undelivered", "paused", "suspended"];
    const PREFIXO_EVENTO = "order.";
    const TAMANHO_ASSINATURA = 200;
    const APLICACAO = "Veste";
    const PREFIXO_CODIGO = "me";
    const TAMANHO_MENSAGEM_LOG = 200;
    // Aviso no painel quando o token vence em até 15 dias (ou já venceu).
    const DIAS_AVISO_VENCIMENTO = 15;
    const SEGUNDOS_DIA = 86400;
    const RESULTADO_OK = "ok";
    const RESULTADO_RECUSADO = "recusado";
    const RESULTADO_INDISPONIVEL = "indisponivel";
    const CEP_DESTINO_TESTE = "01001000";

    /**
     * Há token no config.php (configs antigos, sem a constante, ficam sem cotação).
     */
    public static function isConfigurado() {
        return self::getConfig("MELHOR_ENVIO_TOKEN") !== "";
    }

    /**
     * Cota os itens (ModelCarrinho com variação e produto carregados) do CEP de origem da transportadora até o destino.
     * Devolve os serviços sem erro e aceitos pela transportadora (ModelCotacao, prazo já com o prazo extra), [] se nenhum
     * atende, ou null se a API falhou (o motivo vai para o Log, nunca o token).
     */
    public function cotar($transportadora, $cepDestino, $itens) {
        if (!self::isConfigurado()) {
            return null;
        }

        $produtos = [];
        foreach ($itens as $item) {
            $produto = $item->getProduto();
            // Formato do JSON da API do Melhor Envio: vai direto para o Json::encode.
            $produtos[] = [
                "id" => (string) $item->getIdVariacao(),
                "width" => (int) $produto->getLargura(),
                "height" => (int) $produto->getAltura(),
                "length" => (int) $produto->getComprimento(),
                "weight" => (float) $produto->getPeso(),
                "insurance_value" => Dinheiro::paraDecimal($item->getPrecoCentavos()),
                "quantity" => (int) $item->getQuantidade()
            ];
        }

        $cliente = new HttpCliente();
        $cliente->postJson($this->getUrl(), [
            "from" => ["postal_code" => (string) $transportadora->getCep()],
            "to" => ["postal_code" => (string) $cepDestino],
            "products" => $produtos
        ], $this->getCabecalhos());
        if ($cliente->isErro()) {
            return null;
        }
        if ($cliente->getStatus() === HttpStatus::UNAUTHORIZED) {
            Log::erro("Melhor Envio recusou o token (HTTP 401): renove o MELHOR_ENVIO_TOKEN no config.php.");
            return null;
        }
        if (!$cliente->isSucesso()) {
            Log::erro("Melhor Envio recusou a cotação (HTTP " . $cliente->getStatus() . "): " . $this->getMensagemErro($cliente->getCorpo()));
            return null;
        }

        $servicos = $cliente->getCorpo();
        if (!is_array($servicos)) {
            Log::erro("Melhor Envio devolveu uma cotação fora do formato esperado (HTTP " . $cliente->getStatus() . ").");
            return null;
        }
        $cotacoes = [];
        foreach ($servicos as $servico) {
            $cotacao = $this->montarCotacao($transportadora, $servico);
            if ($cotacao !== null) {
                $cotacoes[] = $cotacao;
            }
        }
        return $cotacoes;
    }

    /**
     * Teste de conexão do painel: cotação mínima (1 produto) do CEP de origem até um CEP fixo. Devolve RESULTADO_OK (2xx),
     * RESULTADO_RECUSADO (401/403: token inválido, vencido ou sem permissão) ou RESULTADO_INDISPONIVEL (sem token, rede ou outro erro).
     */
    public function testar($cepOrigem) {
        if (!self::isConfigurado()) {
            return self::RESULTADO_INDISPONIVEL;
        }
        $cliente = new HttpCliente();
        // Formato do JSON da API do Melhor Envio: vai direto para o Json::encode.
        $cliente->postJson($this->getUrl(), [
            "from" => ["postal_code" => (string) $cepOrigem],
            "to" => ["postal_code" => self::CEP_DESTINO_TESTE],
            "products" => [["id" => "teste", "width" => 11, "height" => 2, "length" => 16, "weight" => 0.3, "insurance_value" => 10, "quantity" => 1]]
        ], $this->getCabecalhos());
        if ($cliente->isErro()) {
            return self::RESULTADO_INDISPONIVEL;
        }
        if ($cliente->getStatus() === HttpStatus::UNAUTHORIZED || $cliente->getStatus() === HttpStatus::FORBIDDEN) {
            Log::erro("Melhor Envio recusou o token no teste de conexão (HTTP " . $cliente->getStatus() . ").");
            return self::RESULTADO_RECUSADO;
        }
        if (!$cliente->isSucesso()) {
            Log::erro("Melhor Envio falhou no teste de conexão (HTTP " . $cliente->getStatus() . "): " . $this->getMensagemErro($cliente->getCorpo()));
            return self::RESULTADO_INDISPONIVEL;
        }
        return self::RESULTADO_OK;
    }

    /**
     * Põe a etiqueta no carrinho do Melhor Envio: remetente = dados legais da loja, destinatário = fotografia do pedido, um
     * volume com os itens (peso somado, alturas empilhadas, a maior largura e o maior comprimento, como a cotação), valor
     * segurado = total dos itens e, com a chave da nota (nota_chave), a nota fiscal; sem ela, declaração de conteúdo
     * (non_commercial). $produtos é o mapa id do produto => ModelProduto (peso e medidas). Devolve a cópia da etiqueta no
     * carrinho (id, protocolo e preço) ou null se a API falhou.
     */
    public function inserirCarrinho($entrega, $pedido, $loja, $produtos) {
        if (!self::isConfigurado()) {
            return null;
        }
        $itens = [];
        $seguroCentavos = 0;
        $peso = 0.0;
        $altura = 0;
        $largura = 0;
        $comprimento = 0;
        foreach ($pedido->getItens() as $item) {
            $produto = $produtos[(int) $item->getIdProduto()];
            $quantidade = (int) $item->getQuantidade();
            $peso += (float) $produto->getPeso() * $quantidade;
            $altura += (int) $produto->getAltura() * $quantidade;
            $largura = max($largura, (int) $produto->getLargura());
            $comprimento = max($comprimento, (int) $produto->getComprimento());
            $seguroCentavos += (int) Dinheiro::paraCentavos((string) $item->getSubtotal());
            // Formato do JSON da API do Melhor Envio: vai direto para o Json::encode.
            $itens[] = [
                "name" => mb_substr($item->getProduto() . " " . $item->getCor() . " " . $item->getTamanho(), 0, 255),
                "quantity" => (string) $quantidade,
                "unitary_value" => Dinheiro::paraTexto(Dinheiro::paraCentavos((string) $item->getPreco()))
            ];
        }
        $opcoes = [
            "insurance_value" => Dinheiro::paraDecimal($seguroCentavos),
            "receipt" => false,
            "own_hand" => false,
            "reverse" => false,
            "non_commercial" => $pedido->getNotaChave() === null,
            "platform" => self::APLICACAO,
            "tags" => [["tag" => "Pedido " . (int) $pedido->getId()]]
        ];
        if ($pedido->getNotaChave() !== null) {
            $opcoes["invoice"] = ["key" => (string) $pedido->getNotaChave()];
        }

        $cliente = new HttpCliente();
        $cliente->postJson($this->getUrl(self::CAMINHO_CARRINHO), [
            "service" => (int) $entrega->getServico(),
            "from" => $this->montarRemetente($loja),
            "to" => $this->montarDestinatario($pedido),
            "products" => $itens,
            "volumes" => [[
                "height" => max(1, $altura),
                "width" => max(1, $largura),
                "length" => max(1, $comprimento),
                "weight" => round($peso, 3)
            ]],
            "options" => $opcoes
        ], $this->getCabecalhos());
        if (!$this->isRespostaValida($cliente, "inserir a etiqueta no carrinho")) {
            return null;
        }
        $corpo = $cliente->getCorpo();
        if (!is_object($corpo) || !isset($corpo->id) || !$this->isIdValido($corpo->id)) {
            Log::erro("Melhor Envio devolveu o carrinho sem o id da etiqueta (HTTP " . $cliente->getStatus() . ").");
            return null;
        }
        $novo = clone $entrega;
        $novo->setExterno(strtolower($corpo->id));
        $novo->setSituacao(ModelEntrega::SITUACAO_CARRINHO)->setPasso(ModelEntrega::PASSO_CARRINHO);
        if (isset($corpo->protocol) && $this->isIdValido($corpo->protocol)) {
            $novo->setProtocolo(mb_substr($corpo->protocol, 0, ModelEntrega::TAMANHO_PROTOCOLO));
        }
        $custo = null;
        if (isset($corpo->price)) {
            $custo = $this->paraCentavos($corpo->price);
        }
        if ($custo !== null && $custo >= 0) {
            $novo->setCusto(Dinheiro::paraTexto($custo));
        }
        return $novo;
    }

    /**
     * Compra a etiqueta do carrinho com o saldo da carteira. Devolve a cópia paga (com o preço da compra) ou null se a API
     * recusou ou não respondeu (saldo insuficiente, rede): quem chama confere no rastreio se a compra aconteceu mesmo assim.
     */
    public function comprar($entrega) {
        $cliente = $this->postEtiqueta(self::CAMINHO_COMPRA, ["orders" => [(string) $entrega->getExterno()]], "comprar a etiqueta");
        if ($cliente === null) {
            return null;
        }
        $corpo = $cliente->getCorpo();
        if (!is_object($corpo) || !isset($corpo->purchase) || !is_object($corpo->purchase)) {
            Log::erro("Melhor Envio devolveu a compra fora do formato esperado (HTTP " . $cliente->getStatus() . ").");
            return null;
        }
        $novo = clone $entrega;
        $novo->setSituacao(ModelEntrega::SITUACAO_PAGA)->setPasso(ModelEntrega::PASSO_PAGA);
        $ordens = [];
        if (isset($corpo->purchase->orders) && is_array($corpo->purchase->orders)) {
            $ordens = $corpo->purchase->orders;
        }
        foreach ($ordens as $ordem) {
            if (is_object($ordem) && isset($ordem->id) && is_string($ordem->id) && strtolower($ordem->id) === $entrega->getExterno()
                && isset($ordem->price)) {
                $custo = $this->paraCentavos($ordem->price);
                if ($custo !== null && $custo >= 0) {
                    $novo->setCusto(Dinheiro::paraTexto($custo));
                }
            }
        }
        return $novo;
    }

    /**
     * Gera a etiqueta paga. Devolve a cópia gerada ou null (quem chama confere no rastreio).
     */
    public function gerar($entrega) {
        $cliente = $this->postEtiqueta(self::CAMINHO_GERACAO, ["orders" => [(string) $entrega->getExterno()]], "gerar a etiqueta");
        if ($cliente === null) {
            return null;
        }
        $resultado = $this->getResultado($cliente->getCorpo(), $entrega->getExterno());
        if ($resultado === null || !isset($resultado->status) || $resultado->status !== true) {
            Log::erro("Melhor Envio não gerou a etiqueta (HTTP " . $cliente->getStatus() . "): " . $this->getMensagemErro($resultado));
            return null;
        }
        $novo = clone $entrega;
        $novo->setSituacao(ModelEntrega::SITUACAO_GERADA)->setPasso(ModelEntrega::PASSO_GERADA);
        return $novo;
    }

    /**
     * URL do PDF da etiqueta (link privado: abre para quem está logado no Melhor Envio), ou null.
     */
    public function imprimir($entrega) {
        $cliente = $this->postEtiqueta(self::CAMINHO_IMPRESSAO, ["mode" => "private", "orders" => [(string) $entrega->getExterno()]], "imprimir a etiqueta");
        if ($cliente === null) {
            return null;
        }
        $corpo = $cliente->getCorpo();
        if (!is_object($corpo) || !isset($corpo->url) || !$this->isUrlEtiqueta($corpo->url)) {
            Log::erro("Melhor Envio devolveu a impressão sem uma URL válida (HTTP " . $cliente->getStatus() . ").");
            return null;
        }
        return $corpo->url;
    }

    /**
     * Cancela a etiqueta (o saldo volta pelo Melhor Envio; a documentação fala em até 12 h depois de aprovado o cancelamento).
     * true se o Melhor Envio confirmou o cancelamento.
     */
    public function cancelar($entrega) {
        $cliente = $this->postEtiqueta(self::CAMINHO_CANCELAMENTO, ["order" => [
            "id" => (string) $entrega->getExterno(),
            "reason_id" => self::MOTIVO_CANCELAMENTO,
            "description" => self::DESCRICAO_CANCELAMENTO
        ]], "cancelar a etiqueta");
        if ($cliente === null) {
            return false;
        }
        $resultado = $this->getResultado($cliente->getCorpo(), $entrega->getExterno());
        if ($resultado === null || !isset($resultado->canceled) || $resultado->canceled !== true) {
            Log::erro("Melhor Envio não cancelou a etiqueta (HTTP " . $cliente->getStatus() . ").");
            return false;
        }
        return true;
    }

    /**
     * Situação atual da etiqueta no Melhor Envio (status, código de rastreio e as datas de cada etapa, que viram eventos):
     * a cópia lida (ver lerEtiqueta) ou null se a API falhou.
     */
    public function rastrear($entrega) {
        $cliente = $this->postEtiqueta(self::CAMINHO_RASTREIO, ["orders" => [(string) $entrega->getExterno()]], "consultar o rastreio");
        if ($cliente === null) {
            return null;
        }
        $dados = $this->getResultado($cliente->getCorpo(), $entrega->getExterno());
        if ($dados === null) {
            Log::erro("Melhor Envio devolveu o rastreio sem a etiqueta pedida (HTTP " . $cliente->getStatus() . ").");
            return null;
        }
        return self::lerEtiqueta($entrega, $dados, null);
    }

    /**
     * Lê os dados de uma etiqueta (resposta do rastreio ou "data" do webhook) numa cópia de $entrega: situacaoProvedor (status
     * traduzido para ModelEntrega::SITUACAO_*, ou pelo nome do evento), o código de rastreio (validado) e os eventos (uma
     * data por etapa; os eventos sem data própria usam updated_at). Nada além disso é lido.
     */
    public static function lerEtiqueta($entrega, $dados, $evento) {
        $lida = clone $entrega;
        $codigoEvento = null;
        if (is_string($evento) && str_starts_with($evento, self::PREFIXO_EVENTO)) {
            $codigoEvento = substr($evento, strlen(self::PREFIXO_EVENTO));
        }
        $situacao = null;
        if (isset($dados->status)) {
            $situacao = ModelEntrega::getSituacaoDoStatus($dados->status);
        }
        if ($situacao === null) {
            $situacao = ModelEntrega::getSituacaoDoStatus($codigoEvento);
        }
        $lida->setSituacaoProvedor($situacao);
        foreach (["tracking", "melhorenvio_tracking", "self_tracking"] as $campo) {
            if (isset($dados->$campo) && is_string($dados->$campo) && ModelPedido::isRastreioValido(strtoupper($dados->$campo))) {
                $lida->setRastreio(strtoupper($dados->$campo));
                break;
            }
        }
        $ocorridos = [];
        foreach (self::DATAS_EVENTO as $campo => $codigo) {
            $data = null;
            if (isset($dados->$campo)) {
                $data = self::lerData($dados->$campo);
            }
            if ($data !== null) {
                $ocorridos[] = self::montarEvento($codigo, $data);
            }
        }
        if ($codigoEvento !== null && in_array($codigoEvento, self::EVENTOS_SEM_DATA, true)) {
            $data = null;
            if (isset($dados->updated_at)) {
                $data = self::lerData($dados->updated_at);
            }
            if ($data === null) {
                $data = DateUtils::currentDateTime();
            }
            $ocorridos[] = self::montarEvento($codigoEvento, $data);
        }
        $lida->setOcorridos($ocorridos);
        return $lida;
    }

    /**
     * Webhook: confere o X-ME-Signature, HMAC-SHA256 do corpo cru com o segredo do aplicativo (config.php). A documentação não
     * diz a codificação (o exemplo parece base64): aceita base64 ou hexadecimal, sempre com hash_equals. Sem segredo = false.
     */
    public static function isAssinaturaValida($corpo, $assinatura) {
        $segredo = self::getConfig("MELHOR_ENVIO_WEBHOOK_SEGREDO");
        if (!is_string($segredo) || $segredo === "" || !is_string($assinatura) || !is_string($corpo)) {
            return false;
        }
        $assinatura = trim($assinatura);
        if ($assinatura === "" || strlen($assinatura) > self::TAMANHO_ASSINATURA) {
            return false;
        }
        $hash = hash_hmac("sha256", $corpo, $segredo, true);
        return hash_equals(base64_encode($hash), $assinatura) || hash_equals(bin2hex($hash), strtolower($assinatura));
    }

    /** Converte um status do rastreio e sua data num evento da entrega. */
    private static function montarEvento($codigo, $data) {
        $evento = new ModelRastreio();
        $evento->setSituacao($codigo);
        $evento->setDescricao(ModelRastreio::getDescricaoPadrao($codigo));
        $evento->setOcorridoEm($data);
        return $evento;
    }

    /**
     * Data do Melhor Envio ("2023-04-17 13:55:05" ou ISO 8601) no formato do banco; null se vazia ou inválida.
     */
    private static function lerData($texto) {
        if (!is_string($texto) || $texto === "" || strlen($texto) > 40) {
            return null;
        }
        $tempo = strtotime($texto);
        if ($tempo === false) {
            return null;
        }
        return date(DateUtils::FORMATO_DATA_HORA, $tempo);
    }

    /**
     * POST de uma ação da etiqueta; devolve o cliente com a resposta 2xx ou null (o motivo vai para o Log).
     */
    private function postEtiqueta($caminho, $dados, $operacao) {
        if (!self::isConfigurado()) {
            return null;
        }
        $cliente = new HttpCliente();
        $cliente->postJson($this->getUrl($caminho), $dados, $this->getCabecalhos());
        if (!$this->isRespostaValida($cliente, $operacao)) {
            return null;
        }
        return $cliente;
    }

    /** Confere a resposta da API; recusa e falha de transporte vão para o Log. */
    private function isRespostaValida($cliente, $operacao) {
        if ($cliente->isErro()) {
            return false;
        }
        if ($cliente->getStatus() === HttpStatus::UNAUTHORIZED) {
            Log::erro("Melhor Envio recusou o token ao " . $operacao . " (HTTP 401): renove o MELHOR_ENVIO_TOKEN no config.php.");
            return false;
        }
        if (!$cliente->isSucesso()) {
            Log::erro("Melhor Envio recusou " . $operacao . " (HTTP " . $cliente->getStatus() . "): " . $this->getMensagemErro($cliente->getCorpo()));
            return false;
        }
        return true;
    }

    /**
     * Respostas da geração, do cancelamento e do rastreio vêm como objeto com o id da etiqueta como chave.
     */
    private function getResultado($corpo, $externo) {
        if (!is_object($corpo)) {
            return null;
        }
        foreach (get_object_vars($corpo) as $chave => $valor) {
            if (strtolower((string) $chave) === strtolower((string) $externo) && is_object($valor)) {
                return $valor;
            }
        }
        return null;
    }

    /**
     * Remetente: os dados legais da loja (quem chama confere antes que estão completos). CPF vai em document e CNPJ em
     * company_document; o telefone sai sem o DDI.
     */
    private function montarRemetente($loja) {
        $remetente = [
            "name" => (string) $loja->getRazaoSocial(),
            "phone" => $this->semDdi((string) $loja->getTelefoneContato()),
            "email" => (string) $loja->getEmailContato(),
            "address" => (string) $loja->getLogradouro(),
            "complement" => (string) $loja->getComplemento(),
            "number" => (string) $loja->getNumero(),
            "district" => (string) $loja->getBairro(),
            "city" => (string) $loja->getCidade(),
            "state_abbr" => (string) $loja->getUf(),
            "country_id" => self::PAIS,
            "postal_code" => (string) $loja->getCep()
        ];
        if (strlen((string) $loja->getDocumento()) === 14) {
            $remetente["company_document"] = (string) $loja->getDocumento();
        } else {
            $remetente["document"] = (string) $loja->getDocumento();
        }
        return $remetente;
    }

    /**
     * Destinatário: a fotografia do pedido (nome, CPF, telefone, e-mail e endereço da compra).
     */
    private function montarDestinatario($pedido) {
        return [
            "name" => (string) $pedido->getNome(),
            "phone" => (string) $pedido->getTelefone(),
            "email" => (string) $pedido->getEmail(),
            "document" => (string) $pedido->getCpf(),
            "address" => (string) $pedido->getLogradouro(),
            "complement" => (string) $pedido->getComplemento(),
            "number" => (string) $pedido->getNumero(),
            "district" => (string) $pedido->getBairro(),
            "city" => (string) $pedido->getCidade(),
            "state_abbr" => (string) $pedido->getUf(),
            "country_id" => self::PAIS,
            "postal_code" => (string) $pedido->getCep()
        ];
    }

    /** Tira o DDI 55 do telefone, deixando só DDD e número. */
    private function semDdi($telefone) {
        if (strlen($telefone) >= 12 && str_starts_with($telefone, self::DDI)) {
            return substr($telefone, strlen(self::DDI));
        }
        return $telefone;
    }

    /**
     * Id e protocolo do Melhor Envio: letras, números e hífen, até 64 caracteres.
     */
    private function isIdValido($texto) {
        return is_string($texto) && preg_match("/^[A-Za-z0-9-]{1," . ModelEntrega::TAMANHO_EXTERNO . "}$/", $texto) === 1;
    }

    /**
     * Só aceita URL HTTPS de um domínio do Melhor Envio, que cabe na coluna.
     */
    private function isUrlEtiqueta($url) {
        if (!is_string($url) || strlen($url) > ModelEntrega::TAMANHO_ETIQUETA || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $host = parse_url($url, PHP_URL_HOST);
        return parse_url($url, PHP_URL_SCHEME) === "https" && is_string($host)
            && ($host === "melhorenvio.com.br" || str_ends_with($host, ".melhorenvio.com.br"));
    }

    /**
     * Vencimento do token (timestamp do `exp` do payload do JWT); null se o token não é um JWT legível ou não tem `exp`.
     */
    public static function getVencimento($token = null) {
        if ($token === null) {
            $token = self::getConfig("MELHOR_ENVIO_TOKEN");
        }
        if (!is_string($token)) {
            return null;
        }
        $partes = explode(".", $token);
        if (count($partes) !== 3) {
            return null;
        }
        $payload = base64_decode(strtr($partes[1], "-_", "+/"), true);
        if ($payload === false) {
            return null;
        }
        $dados = json_decode($payload);
        if (!is_object($dados) || !isset($dados->exp) || !is_numeric($dados->exp)) {
            return null;
        }
        return (int) $dados->exp;
    }

    /**
     * Dias inteiros até o vencimento (negativo se já venceu); null sem vencimento legível.
     */
    public static function getDiasParaVencer($token = null, $agora = null) {
        $vencimento = self::getVencimento($token);
        if ($vencimento === null) {
            return null;
        }
        if ($agora === null) {
            $agora = time();
        }
        return (int) floor(($vencimento - $agora) / self::SEGUNDOS_DIA);
    }

    /**
     * Situação para o painel; vencido ou a 15 dias ou menos de vencer, leva o aviso.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $situacao = new stdClass();
        $situacao->configurado = self::isConfigurado();
        $situacao->sandbox = self::getConfig("MELHOR_ENVIO_SANDBOX") !== false;
        $situacao->venceEm = null;
        $situacao->diasParaVencer = null;
        $situacao->aviso = null;
        $vencimento = null;
        if ($situacao->configurado) {
            $vencimento = self::getVencimento();
        }
        if ($vencimento === null) {
            return $situacao;
        }
        $dias = self::getDiasParaVencer();
        $situacao->venceEm = date("Y-m-d", $vencimento);
        $situacao->diasParaVencer = $dias;
        if ($dias < 0) {
            $situacao->aviso = "O token do Melhor Envio venceu. Gere outro e atualize o config.php.";
        } else if ($dias <= self::DIAS_AVISO_VENCIMENTO) {
            $situacao->aviso = "O token do Melhor Envio vence em " . $dias . " dia(s). Gere outro e atualize o config.php.";
        }
        return $situacao;
    }

    /**
     * Um serviço da resposta vira ModelCotacao; null se veio com erro (ex.: não atende o trecho), sem preço ou se não é
     * um dos serviços aceitos pela transportadora. Usa custom_price/custom_delivery_time (com as regras da conta).
     */
    private function montarCotacao($transportadora, $servico) {
        if (!is_object($servico) || !isset($servico->id) || !empty($servico->error)) {
            return null;
        }
        if (!$transportadora->isServicoAceito($servico->id)) {
            return null;
        }

        $preco = null;
        if (isset($servico->custom_price)) {
            $preco = $servico->custom_price;
        } else if (isset($servico->price)) {
            $preco = $servico->price;
        }
        $centavos = $this->paraCentavos($preco);
        if ($centavos === null || $centavos < 0) {
            return null;
        }

        $prazo = 0;
        if (isset($servico->custom_delivery_time)) {
            $prazo = (int) $servico->custom_delivery_time;
        } else if (isset($servico->delivery_time)) {
            $prazo = (int) $servico->delivery_time;
        }

        $empresa = $transportadora->getNome();
        if (isset($servico->company) && is_object($servico->company) && isset($servico->company->name)) {
            $empresa = (string) $servico->company->name;
        }
        $nome = "";
        if (isset($servico->name)) {
            $nome = (string) $servico->name;
        }

        $cotacao = new ModelCotacao();
        $cotacao->setCodigo(self::PREFIXO_CODIGO . "-" . (int) $transportadora->getId() . "-" . (int) $servico->id);
        $cotacao->setIdTransportadora((int) $transportadora->getId());
        $cotacao->setTransportadora($empresa);
        $cotacao->setServico($nome);
        $cotacao->setValorCentavos($centavos);
        $cotacao->setPrazo($prazo + (int) $transportadora->getPrazoExtra());
        return $cotacao;
    }

    /**
     * O preço chega como texto ("37.79"); se vier número, passa por texto com duas casas antes de virar centavos.
     */
    private function paraCentavos($preco) {
        if (is_int($preco) || is_float($preco)) {
            $preco = number_format((float) $preco, 2, ".", "");
        }
        if (!is_string($preco)) {
            return null;
        }
        return Dinheiro::paraCentavos($preco);
    }

    /**
     * Mensagem da API para o log, curta e sem dados da requisição.
     */
    private function getMensagemErro($corpo) {
        if (is_object($corpo) && isset($corpo->message) && is_string($corpo->message)) {
            return mb_substr(Log::mascarar($corpo->message), 0, self::TAMANHO_MENSAGEM_LOG);
        }
        if (is_object($corpo) && isset($corpo->error) && is_string($corpo->error)) {
            return mb_substr(Log::mascarar($corpo->error), 0, self::TAMANHO_MENSAGEM_LOG);
        }
        return "sem mensagem";
    }

    /** Monta a URL do caminho no ambiente sandbox ou produção. */
    private function getUrl($caminho = self::CAMINHO_COTACAO) {
        if (self::getConfig("MELHOR_ENVIO_SANDBOX") === false) {
            return self::HOST_PRODUCAO . $caminho;
        }
        return self::HOST_SANDBOX . $caminho;
    }

    /** Cabeçalhos de autorização e identificação da aplicação. */
    private function getCabecalhos() {
        return [
            "Authorization: Bearer " . self::getConfig("MELHOR_ENVIO_TOKEN"),
            "User-Agent: " . $this->getUserAgent()
        ];
    }

    /**
     * A API exige o nome da aplicação e um e-mail de contato técnico: "Veste (email@dominio)".
     */
    private function getUserAgent() {
        $email = self::getConfig("MELHOR_ENVIO_EMAIL");
        if ($email === "" && defined("EMAIL_REMETENTE")) {
            $email = constant("EMAIL_REMETENTE");
        }
        return self::APLICACAO . " (" . $email . ")";
    }

    /**
     * Constante do config.php; texto vazio se não existir (o sandbox vale como true).
     */
    private static function getConfig($nome) {
        if (!defined($nome)) {
            if ($nome === "MELHOR_ENVIO_SANDBOX") {
                return true;
            }
            return "";
        }
        $valor = constant($nome);
        if (is_string($valor)) {
            return trim($valor);
        }
        return $valor;
    }

}
