<?php

namespace Controller;

use Model\ModelCotacao;
use Model\ModelCarrinho;
use Model\ModelTransportadora;
use Persistencia\PersistenciaCarrinho;
use Persistencia\PersistenciaFuncionalidade;
use Persistencia\PersistenciaTransportadora;
use Utils\HttpStatus;
use Utils\MelhorEnvio;
use Utils\Validate;
use Utils\ViaCep;

/**
 * Cotação do frete do carrinho (público): lê os itens do carrinho (da conta do cliente logado ou do cookie) no servidor (nunca da tela), cota em cada
 * transportadora ativa do Melhor Envio e acrescenta a retirada na loja, se ativa. Os valores são só para exibição; o pedido
 * cota de novo no servidor. Também consulta o endereço pelo CEP (ViaCEP) para o checkout.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ControllerFrete extends ControllerPadrao {

    const MENSAGEM_INDISPONIVEL = "Cálculo de frete indisponível no momento.";
    const MENSAGEM_CEP_INVALIDO = "Informe um CEP válido, com 8 números.";
    const MENSAGEM_CEP_INDISPONIVEL = "Busca de endereço indisponível no momento. Preencha o endereço.";

    // Resultado da última cotarEntregas: o Melhor Envio falhou / havia transportadora do Melhor Envio para cotar.
    private $falhaCotacao = false;
    private $cotouEntrega = false;

    /**
     * POST: cep (8 dígitos; aceita o hífen). Responde ModelCotacao[] (entregas do mais barato ao mais caro e a retirada no
     * fim); se o Melhor Envio falhar, vem só a retirada com o aviso em meta; 503 quando não sobra nenhuma opção (API fora ou nada ativo).
     */
    public function cotar() {
        $validate = new Validate();
        $cep = $this->getTexto("cep");
        if ($cep !== null) {
            $cep = str_replace("-", "", $cep);
        }
        if (!ModelTransportadora::isCepValido($cep)) {
            $validate->addError("cep", self::MENSAGEM_CEP_INVALIDO);
            $this->responderErroValidacao($validate);
            return;
        }

        $itens = $this->carregarItensDisponiveis();
        if ($itens === null) {
            $this->responderErroInterno();
            return;
        }
        if (count($itens) === 0) {
            $validate->addError("carrinho", "Seu carrinho não tem itens disponíveis para calcular o frete.");
            $this->responderErroValidacao($validate);
            return;
        }

        $this->responderCotacao($cep, $itens);
    }

    /**
     * POST (página do produto): id_variacao e cep (8 dígitos; aceita o hífen). Cota UMA unidade da variação, sem mexer na
     * carrinho; variação inexistente, de produto fora da loja ou sem disponível = 422 (id_variacao). Responde como o cotar.
     */
    public function cotarProduto() {
        $validate = new Validate();
        $idVariacao = $this->getInteiro("id_variacao");
        $cep = $this->getTexto("cep");
        if ($cep !== null) {
            $cep = str_replace("-", "", $cep);
        }
        if (!ModelTransportadora::isCepValido($cep)) {
            $validate->addError("cep", self::MENSAGEM_CEP_INVALIDO);
        }
        $validate->required("id_variacao", $idVariacao);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        // Item só em memória, no formato do carrinho, para reaproveitar a cotação; nada é gravado.
        $item = new ModelCarrinho();
        $item->setIdVariacao($idVariacao);
        $item->setQuantidade(1);
        $persistencia = new PersistenciaCarrinho();
        $itens = $persistencia->carregarRelacionamentos([$item]);
        if ($itens === null) {
            $this->responderErroInterno();
            return;
        }
        if (!$itens[0]->isDisponivel()) {
            $validate->addError("id_variacao", "Este produto não está disponível para calcular o frete.");
            $this->responderErroValidacao($validate);
            return;
        }
        $this->responderCotacao($cep, $itens);
    }

    /**
     * Cota os itens até o CEP e responde: 200 com as opções (e o aviso em meta se o Melhor Envio falhou), 503 se não sobra nenhuma.
     */
    private function responderCotacao($cep, $itens) {
        $entregas = $this->cotarEntregas($cep, $itens);
        if ($entregas === null) {
            $this->responderErroInterno();
            return;
        }
        // Sem nenhuma forma de entrega ativa, ou com a API fora e sem a retirada: não há o que mostrar.
        if (($this->falhaCotacao || !$this->cotouEntrega) && count($entregas) === 0) {
            $this->responderErro(self::MENSAGEM_INDISPONIVEL, HttpStatus::SERVICE_UNAVAILABLE);
            return;
        }

        $aviso = null;
        if ($this->falhaCotacao) {
            $aviso = self::MENSAGEM_INDISPONIVEL;
        }
        $this->responderSucesso($entregas, HttpStatus::OK, $aviso);
    }

    /**
     * GET ?cep= (8 dígitos; aceita o hífen): endereço do CEP pelo ViaCEP ({cep, logradouro, bairro, cidade, uf}). CEP
     * inválido ou desconhecido responde 422; ViaCEP fora, 503 (a tela deixa o cliente digitar).
     */
    public function cep() {
        $validate = new Validate();
        $cep = $this->getQueryTexto("cep");
        if ($cep !== null) {
            $cep = str_replace("-", "", $cep);
        }
        if (!ModelTransportadora::isCepValido($cep)) {
            $validate->addError("cep", self::MENSAGEM_CEP_INVALIDO);
            $this->responderErroValidacao($validate);
            return;
        }
        $viaCep = new ViaCep();
        $resultado = $viaCep->consultar($cep);
        if ($resultado === null) {
            $this->responderErro(self::MENSAGEM_CEP_INDISPONIVEL, HttpStatus::SERVICE_UNAVAILABLE);
            return;
        }
        if ($resultado === ViaCep::NAO_ENCONTRADO) {
            $validate->addError("cep", "CEP não encontrado. Confira os números ou preencha o endereço.");
            $this->responderErroValidacao($validate);
            return;
        }
        $this->responderSucesso($viaCep);
    }

    /**
     * Opções de entrega até o CEP: serviços de cada transportadora ativa do Melhor Envio (do mais barato ao mais caro) e a retirada no fim; sem CEP, só a retirada.
     * Chamada externa: nunca dentro de transação. Devolve ModelCotacao[] ou null (erro no banco); usado pelo cotar e pelo pedido.
     */
    protected function cotarEntregas($cep, $itens) {
        $this->falhaCotacao = false;
        $this->cotouEntrega = false;
        $persistencia = new PersistenciaTransportadora();
        $transportadoras = $persistencia->getAtivas();
        if ($transportadoras === null) {
            return null;
        }

        $entregas = [];
        $retirada = null;
        $melhorEnvio = new MelhorEnvio();
        $funcionalidade = new PersistenciaFuncionalidade();
        foreach ($transportadoras as $transportadora) {
            // F03: Melhor Envio e retirada desligados não entram na cotação
            if (!$funcionalidade->isEntregaAtiva($transportadora->getTipo())) {
                continue;
            }
            if ($transportadora->isMelhorEnvio() && $transportadora->getCep() !== null && $cep !== null) {
                $this->cotouEntrega = true;
                $cotacoes = $melhorEnvio->cotar($transportadora, $cep, $itens);
                if ($cotacoes === null) {
                    $this->falhaCotacao = true;
                } else {
                    $entregas = array_merge($entregas, $cotacoes);
                }
            } else if ($transportadora->isRetirada() && $retirada === null) {
                $retirada = $this->montarRetirada($transportadora);
            }
        }

        usort($entregas, function ($a, $b) {
            return $a->getValorCentavos() <=> $b->getValorCentavos();
        });
        if ($retirada !== null) {
            $entregas[] = $retirada;
        }
        return $entregas;
    }

    /**
     * Todos os itens do carrinho do dono (getDonoCarrinho), com variação (e reservado), produto, cor e tamanho; [] sem dono,
     * null se deu erro.
     */
    protected function carregarCarrinho($dono) {
        if ($dono === null) {
            return [];
        }
        $persistencia = new PersistenciaCarrinho();
        return $persistencia->carregarRelacionamentos($persistencia->getByDono($dono));
    }

    /**
     * Itens do carrinho que podem ser comprados agora, com variação e produto (peso e medidas) carregados.
     * Sem carrinho, lista vazia; null se deu erro no banco.
     */
    private function carregarItensDisponiveis() {
        $itens = $this->carregarCarrinho($this->getDonoCarrinho());
        if ($itens === null) {
            return null;
        }
        $disponiveis = [];
        foreach ($itens as $item) {
            if ($item->isDisponivel()) {
                $disponiveis[] = $item;
            }
        }
        return $disponiveis;
    }

    /**
     * A retirada na loja como opção de entrega: grátis, com o prazo de separação e o endereço e horário.
     */
    private function montarRetirada($transportadora) {
        $cotacao = new ModelCotacao();
        $cotacao->setCodigo(ModelCotacao::PREFIXO_RETIRADA . "-" . (int) $transportadora->getId());
        $cotacao->setIdTransportadora((int) $transportadora->getId());
        $cotacao->setTransportadora($transportadora->getNome());
        $cotacao->setServico("Retirada na loja");
        $cotacao->setValorCentavos(0);
        $cotacao->setPrazo((int) $transportadora->getPrazoExtra());
        $cotacao->setRetirada(true);
        $cotacao->setDescricao($transportadora->getDescricao());
        return $cotacao;
    }

}
