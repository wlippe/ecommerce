<?php

namespace Controller;

use Model\ModelCarrinho;
use Model\ModelCotacao;
use Model\ModelTransportadora;
use Persistencia\PersistenciaCarrinho;
use Persistencia\PersistenciaTransportadora;
use Utils\Cookie;
use Utils\HttpStatus;
use Utils\MelhorEnvio;
use Utils\Validate;

/**
 * Cotação do frete do carrinho (público, sem login): lê os itens do cookie no servidor (nunca da tela), cota em cada
 * transportadora ativa do Melhor Envio e acrescenta a retirada na loja, se ativa. Os valores são só para exibição; o pedido
 * cota de novo no servidor.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ControllerFrete extends ControllerPadrao {

    const MENSAGEM_INDISPONIVEL = "Cálculo de frete indisponível no momento.";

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
            $validate->addError("cep", "Informe um CEP válido, com 8 números.");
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

        $persistencia = new PersistenciaTransportadora();
        $transportadoras = $persistencia->getAtivas();
        if ($transportadoras === null) {
            $this->responderErroInterno();
            return;
        }

        // A chamada externa acontece fora de qualquer transação; a transportadora manual ainda não cota.
        $entregas = [];
        $retirada = null;
        $cotou = false;
        $falhou = false;
        $melhorEnvio = new MelhorEnvio();
        foreach ($transportadoras as $transportadora) {
            if ($transportadora->isMelhorEnvio() && $transportadora->getCep() !== null) {
                $cotou = true;
                $cotacoes = $melhorEnvio->cotar($transportadora, $cep, $itens);
                if ($cotacoes === null) {
                    $falhou = true;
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
        // Sem nenhuma forma de entrega ativa, ou com a API fora e sem a retirada: não há o que mostrar.
        if (($falhou || !$cotou) && count($entregas) === 0) {
            $this->responderErro(self::MENSAGEM_INDISPONIVEL, HttpStatus::SERVICE_UNAVAILABLE);
            return;
        }

        $aviso = null;
        if ($falhou) {
            $aviso = self::MENSAGEM_INDISPONIVEL;
        }
        $this->responderSucesso($entregas, HttpStatus::OK, $aviso);
    }

    /**
     * Itens do carrinho do cookie que podem ser comprados agora, com variação e produto (peso e medidas) carregados.
     * Sem cookie válido, lista vazia; null se deu erro no banco.
     */
    private function carregarItensDisponiveis() {
        $token = Cookie::get(ControllerCarrinho::COOKIE_CARRINHO);
        if (!ModelCarrinho::isTokenValido($token)) {
            return [];
        }
        $persistencia = new PersistenciaCarrinho();
        $itens = $persistencia->carregarRelacionamentos($persistencia->getByChave(ModelCarrinho::getChavePorToken($token)));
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
        $cotacao->setCodigo("retirada-" . (int) $transportadora->getId());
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
