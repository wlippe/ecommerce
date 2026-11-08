<?php

namespace Controller;

use Model\ModelCarrinho;
use Model\ModelVariacao;
use Persistencia\PersistenciaCarrinho;
use Persistencia\PersistenciaProduto;
use Persistencia\PersistenciaVariacao;
use Utils\Cookie;
use Utils\Validate;

/**
 * API pública do carrinho do visitante, identificado pelo cookie LUCICARRINHO (token aleatório; o banco guarda o hash).
 * O cookie só é criado na primeira inclusão; preço e estoque vêm sempre do banco, nunca da tela.
 * @author Walter Felipe Bachmann
 * @since 07/11/2026
 */
class ControllerCarrinho extends ControllerPadrao {

    const COOKIE_CARRINHO = "LUCICARRINHO";
    const MENSAGEM_INDISPONIVEL = "Este produto não está disponível para compra.";
    const MENSAGEM_FORA_DO_CARRINHO = "Este item não está mais no carrinho. Atualize a página.";

    /**
     * GET: itens do carrinho com preço, subtotal e estoque recalculados. Sem cookie válido, lista vazia (nada é criado).
     */
    public function listar() {
        $token = $this->getToken();
        if ($token === null) {
            $this->responderSucesso([]);
            return;
        }
        $this->responderItens(ModelCarrinho::getChavePorToken($token));
    }

    /**
     * POST: id_variacao e quantidade (>= 1), somada à que já está no carrinho. Cria o cookie se ainda não existir.
     */
    public function adicionar() {
        $validate = new Validate();
        $idVariacao = $this->lerIdVariacao($validate);
        $quantidade = $this->lerQuantidade($validate);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $variacao = $this->carregarVariacao($idVariacao, $validate);
        if ($variacao === null) {
            $this->responderFalha($validate);
            return;
        }

        $token = $this->getToken();
        if ($token === null) {
            $token = ModelCarrinho::gerarToken();
        }
        $chave = ModelCarrinho::getChavePorToken($token);
        if (!$this->incluir($chave, $variacao, $quantidade, $validate)) {
            $this->responderFalha($validate);
            return;
        }

        $this->renovarCookie($token);
        $this->responderItens($chave);
    }

    /**
     * POST: id_variacao e quantidade (>= 1): define a quantidade do item que já está no carrinho.
     */
    public function alterar() {
        $validate = new Validate();
        $idVariacao = $this->lerIdVariacao($validate);
        $quantidade = $this->lerQuantidade($validate);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $token = $this->getToken();
        if ($token === null) {
            $this->responderNaoEncontrado(self::MENSAGEM_FORA_DO_CARRINHO);
            return;
        }
        $variacao = $this->carregarVariacao($idVariacao, $validate);
        if ($variacao === null) {
            $this->responderFalha($validate);
            return;
        }

        $chave = ModelCarrinho::getChavePorToken($token);
        $persistencia = new PersistenciaCarrinho();
        $item = $persistencia->getByChaveVariacao($chave, $idVariacao);
        if ($item === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($item === null) {
            $this->responderNaoEncontrado(self::MENSAGEM_FORA_DO_CARRINHO);
            return;
        }
        if ($quantidade > $variacao->getDisponivel()) {
            $validate->addError("quantidade", $this->getMensagemEstoque($variacao->getDisponivel()));
            $this->responderErroValidacao($validate);
            return;
        }

        $item->setQuantidade($quantidade);
        if (!$persistencia->altera($item)) {
            $this->responderErroInterno();
            return;
        }
        $this->renovarCookie($token);
        $this->responderItens($chave);
    }

    /**
     * POST: id_variacao; retira o item do carrinho (sem o item, só devolve a lista).
     */
    public function remover() {
        $validate = new Validate();
        $idVariacao = $this->lerIdVariacao($validate);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $token = $this->getToken();
        if ($token === null) {
            $this->responderSucesso([]);
            return;
        }
        $chave = ModelCarrinho::getChavePorToken($token);
        $persistencia = new PersistenciaCarrinho();
        if (!$persistencia->removerItem($chave, $idVariacao)) {
            $this->responderErroInterno();
            return;
        }
        $this->renovarCookie($token);
        $this->responderItens($chave);
    }

    /**
     * Token do cookie, só se tiver o formato esperado; senão null (carrinho vazio).
     */
    private function getToken() {
        $token = Cookie::get(self::COOKIE_CARRINHO);
        if (!ModelCarrinho::isTokenValido($token)) {
            return null;
        }
        return $token;
    }

    /**
     * A cada escrita o cookie volta a valer 30 dias.
     */
    private function renovarCookie($token) {
        Cookie::set(self::COOKIE_CARRINHO, $token, ModelCarrinho::MINUTOS_COOKIE * 60);
    }

    private function lerIdVariacao($validate) {
        $idVariacao = $this->getInteiro("id_variacao");
        if ($idVariacao === null || $idVariacao < 1) {
            $validate->addError("id_variacao", "Escolha a cor e o tamanho do produto.");
        }
        return $idVariacao;
    }

    private function lerQuantidade($validate) {
        $quantidade = $this->getInteiro("quantidade");
        if ($quantidade === null || $quantidade < 1) {
            $validate->addError("quantidade", "Informe uma quantidade de pelo menos 1 unidade.");
        }
        if ($quantidade !== null && $quantidade > ModelVariacao::QUANTIDADE_MAXIMA) {
            $validate->addError("quantidade", "Quantidade acima do estoque disponível.");
        }
        return $quantidade;
    }

    /**
     * Variação com o produto e o reservado carregados, só se existir e o produto estiver publicado. Retorna null com erro
     * no Validate (indisponível) ou sem erro (falha no banco).
     */
    private function carregarVariacao($idVariacao, $validate) {
        $persistenciaVariacao = new PersistenciaVariacao();
        $variacao = $persistenciaVariacao->getById($idVariacao);
        if ($variacao === null) {
            if (!$persistenciaVariacao->isErro()) {
                $validate->addError("id_variacao", self::MENSAGEM_INDISPONIVEL);
            }
            return null;
        }
        if (!$persistenciaVariacao->carregarReservado([$variacao])) {
            return null;
        }

        $persistenciaProduto = new PersistenciaProduto();
        $produto = $persistenciaProduto->getById($variacao->getIdProduto());
        if ($produto === null && $persistenciaProduto->isErro()) {
            return null;
        }
        if ($produto === null || !$produto->isPublicado()) {
            $validate->addError("id_variacao", self::MENSAGEM_INDISPONIVEL);
            return null;
        }
        $variacao->setProduto($produto);
        return $variacao;
    }

    /**
     * Inclui a variação ou soma ao item existente, sem passar do disponível (físico menos reservas ativas) nem do limite de
     * itens diferentes.
     * Retorna false com erro no Validate (regra violada) ou sem erro (falha no banco).
     */
    private function incluir($chave, $variacao, $quantidade, $validate) {
        $estoque = $variacao->getDisponivel();
        $persistencia = new PersistenciaCarrinho();
        $item = $persistencia->getByChaveVariacao($chave, $variacao->getId());
        if ($item === null && $persistencia->isErro()) {
            return false;
        }

        if ($item === null) {
            $total = $persistencia->contarPorChave($chave);
            if ($total === null) {
                return false;
            }
            if ($total >= ModelCarrinho::LIMITE_ITENS) {
                $validate->addError("id_variacao", "O carrinho aceita até " . ModelCarrinho::LIMITE_ITENS . " produtos diferentes.");
                return false;
            }
            if ($quantidade > $estoque) {
                $validate->addError("quantidade", $this->getMensagemEstoque($estoque));
                return false;
            }

            $item = new ModelCarrinho();
            $item->setChave($chave);
            $item->setIdVariacao((int) $variacao->getId());
            $item->setQuantidade($quantidade);
            if ($persistencia->insere($item) !== null) {
                return true;
            }
            if (!$persistencia->isDuplicidade()) {
                return false;
            }
            // Outra requisição incluiu o mesmo item agora: soma a quantidade a ele.
            $item = $persistencia->getByChaveVariacao($chave, $variacao->getId());
            if ($item === null) {
                return false;
            }
        }

        $somou = $persistencia->somarQuantidade($item, $quantidade, $estoque);
        if ($somou === null) {
            return false;
        }
        if (!$somou) {
            $mensagem = $this->getMensagemEstoque($estoque);
            if ($estoque > 0) {
                $mensagem .= " Você já tem " . (int) $item->getQuantidade() . " no carrinho.";
            }
            $validate->addError("quantidade", $mensagem);
        }
        return $somou;
    }

    private function getMensagemEstoque($estoque) {
        if ($estoque <= 0) {
            return "Este item está sem estoque no momento.";
        }
        if ($estoque === 1) {
            return "Só há 1 unidade disponível deste item.";
        }
        return "Só há " . $estoque . " unidades disponíveis deste item.";
    }

    /**
     * Regra violada (erro no Validate) responde 422; sem erro, foi falha no banco: 500 com mensagem genérica.
     */
    private function responderFalha($validate) {
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }
        $this->responderErroInterno();
    }

    private function responderItens($chave) {
        $persistencia = new PersistenciaCarrinho();
        $itens = $persistencia->carregarRelacionamentos($persistencia->getByChave($chave));
        if ($itens === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($itens);
    }

}
