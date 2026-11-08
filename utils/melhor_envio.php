<?php

namespace Utils;

use Model\ModelCotacao;

/**
 * Cotação de frete na API do Melhor Envio (POST /api/v2/me/shipment/calculate), sem SDK, com o token de acesso do
 * config.php (MELHOR_ENVIO_TOKEN; MELHOR_ENVIO_SANDBOX escolhe o ambiente). Cada item do carrinho vai como um produto
 * (medidas, peso, valor segurado e quantidade) e o próprio Melhor Envio monta os pacotes.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class MelhorEnvio {

    const URL_SANDBOX = "https://sandbox.melhorenvio.com.br/api/v2/me/shipment/calculate";
    const URL_PRODUCAO = "https://melhorenvio.com.br/api/v2/me/shipment/calculate";
    const APLICACAO = "Veste";
    const PREFIXO_CODIGO = "me";
    const TAMANHO_MENSAGEM_LOG = 200;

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
        ], [
            "Authorization: Bearer " . self::getConfig("MELHOR_ENVIO_TOKEN"),
            "User-Agent: " . $this->getUserAgent()
        ]);
        if ($cliente->isErro()) {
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
            return mb_substr($corpo->message, 0, self::TAMANHO_MENSAGEM_LOG);
        }
        if (is_object($corpo) && isset($corpo->error) && is_string($corpo->error)) {
            return mb_substr($corpo->error, 0, self::TAMANHO_MENSAGEM_LOG);
        }
        return "sem mensagem";
    }

    private function getUrl() {
        if (self::getConfig("MELHOR_ENVIO_SANDBOX") === false) {
            return self::URL_PRODUCAO;
        }
        return self::URL_SANDBOX;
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
