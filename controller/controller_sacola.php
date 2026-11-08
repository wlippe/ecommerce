<?php

namespace Controller;

use Model\ModelSacola;
use Model\ModelVariacao;
use Persistencia\PersistenciaSacola;
use Persistencia\PersistenciaProduto;
use Persistencia\PersistenciaVariacao;
use Utils\Cookie;
use Utils\Validate;

/**
 * API pública da sacola do visitante, identificado pelo cookie LUCISACOLA (token aleatório; o banco guarda o hash).
 * O cookie só é criado na primeira inclusão; preço e estoque vêm sempre do banco, nunca da tela.
 * @author Walter Felipe Bachmann
 * @since 07/11/2026
 */
class ControllerSacola extends ControllerPadrao {

    const COOKIE_SACOLA = "LUCISACOLA";
    const MENSAGEM_INDISPONIVEL = "Este produto não está disponível para compra.";
    const MENSAGEM_FORA_DO_SACOLA = "Este item não está mais na sacola. Atualize a página.";

    /**
     * GET: itens da sacola com preço, subtotal e estoque recalculados. Sem cookie válido, lista vazia (nada é criado).
     */
    public function listar() {
        $token = $this->getToken();
        if ($token === null) {
            $this->responderSucesso([]);
            return;
        }
        $this->responderItens(ModelSacola::getChavePorToken($token));
    }

    /**
     * POST: id_variacao e quantidade (>= 1), somada à que já está na sacola. Cria o cookie se ainda não existir.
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
            $token = ModelSacola::gerarToken();
        }
        $chave = ModelSacola::getChavePorToken($token);
        if (!$this->incluir($chave, $variacao, $quantidade, $validate)) {
            $this->responderFalha($validate);
            return;
        }

        $this->renovarCookie($token);
        $this->responderItens($chave);
    }

    /**
     * POST: id_variacao e quantidade (>= 1): define a quantidade do item que já está na sacola.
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
            $this->responderNaoEncontrado(self::MENSAGEM_FORA_DO_SACOLA);
            return;
        }
        $variacao = $this->carregarVariacao($idVariacao, $validate);
        if ($variacao === null) {
            $this->responderFalha($validate);
            return;
        }

        $chave = ModelSacola::getChavePorToken($token);
        $persistencia = new PersistenciaSacola();
        $item = $persistencia->getByChaveVariacao($chave, $idVariacao);
        if ($item === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($item === null) {
            $this->responderNaoEncontrado(self::MENSAGEM_FORA_DO_SACOLA);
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
     * POST: id_variacao; retira o item da sacola (sem o item, só devolve a lista).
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
        $chave = ModelSacola::getChavePorToken($token);
        $persistencia = new PersistenciaSacola();
        if (!$persistencia->removerItem($chave, $idVariacao)) {
            $this->responderErroInterno();
            return;
        }
        $this->renovarCookie($token);
        $this->responderItens($chave);
    }

    /**
     * Token do cookie, só se tiver o formato esperado; senão null (sacola vazia).
     */
    private function getToken() {
        $token = Cookie::get(self::COOKIE_SACOLA);
        if (!ModelSacola::isTokenValido($token)) {
            return null;
        }
        return $token;
    }

    /**
     * A cada escrita o cookie volta a valer 30 dias.
     */
    private function renovarCookie($token) {
        Cookie::set(self::COOKIE_SACOLA, $token, ModelSacola::MINUTOS_COOKIE * 60);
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
        $persistencia = new PersistenciaSacola();
        $item = $persistencia->getByChaveVariacao($chave, $variacao->getId());
        if ($item === null && $persistencia->isErro()) {
            return false;
        }

        if ($item === null) {
            $total = $persistencia->contarPorChave($chave);
            if ($total === null) {
                return false;
            }
            if ($total >= ModelSacola::LIMITE_ITENS) {
                $validate->addError("id_variacao", "A sacola aceita até " . ModelSacola::LIMITE_ITENS . " produtos diferentes.");
                return false;
            }
            if ($quantidade > $estoque) {
                $validate->addError("quantidade", $this->getMensagemEstoque($estoque));
                return false;
            }

            $item = new ModelSacola();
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
                $mensagem .= " Você já tem " . (int) $item->getQuantidade() . " na sacola.";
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
        $persistencia = new PersistenciaSacola();
        $itens = $persistencia->carregarRelacionamentos($persistencia->getByChave($chave));
        if ($itens === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($itens);
    }

}
