<?php

namespace Controller;

use Model\ModelCarrinho;
use Model\ModelVariacao;
use Persistencia\PersistenciaCarrinho;
use Persistencia\PersistenciaProduto;
use Persistencia\PersistenciaVariacao;
use Utils\Conexao;
use Utils\Cookie;
use Utils\HttpStatus;
use Utils\Log;
use Utils\Validate;

/**
 * API pública do carrinho. O visitante (e o administrador) é identificado pelo cookie LUCICARRINHO (token aleatório; o banco
 * guarda o hash); o cliente logado usa o carrinho da conta (sem cookie), em qualquer aparelho. Ao entrar, os itens do cookie
 * passam para a conta. O cookie só é criado na primeira inclusão; preço e estoque vêm sempre do banco, nunca da tela.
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
        $dono = $this->getDonoCarrinho();
        if ($dono === null) {
            $this->responderSucesso([]);
            return;
        }
        $this->responderItens($dono);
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

        $dono = $this->getDonoCarrinho();
        $token = null;
        if ($dono === null) {
            $token = ModelCarrinho::gerarToken();
            $dono = ModelCarrinho::getChavePorToken($token);
        }
        if (!$this->incluir($dono, $variacao, $quantidade, $validate)) {
            $this->responderFalha($validate);
            return;
        }

        $this->renovarCookie($dono, $token);
        $this->responderItens($dono);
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

        $dono = $this->getDonoCarrinho();
        if ($dono === null) {
            $this->responderNaoEncontrado(self::MENSAGEM_FORA_DO_CARRINHO);
            return;
        }
        $variacao = $this->carregarVariacao($idVariacao, $validate);
        if ($variacao === null) {
            $this->responderFalha($validate);
            return;
        }

        $persistencia = new PersistenciaCarrinho();
        $item = $persistencia->getByDonoVariacao($dono, $idVariacao);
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
        $this->renovarCookie($dono);
        $this->responderItens($dono);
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

        $dono = $this->getDonoCarrinho();
        if ($dono === null) {
            $this->responderSucesso([]);
            return;
        }
        $persistencia = new PersistenciaCarrinho();
        if (!$persistencia->removerItem($dono, $idVariacao)) {
            $this->responderErroInterno();
            return;
        }
        $this->renovarCookie($dono);
        $this->responderItens($dono);
    }

    /**
     * Passa os itens do cookie do visitante para o carrinho da conta (chamado ao entrar, do cliente). Numa transação: trava as
     * variações (id crescente), soma a quantidade do cookie à da conta sem passar do disponível nem de LIMITE_ITENS (o que
     * não couber é descartado), apaga as linhas do cookie e, depois do commit, o cookie. Falha vai para o Log e não impede
     * o login: o carrinho do cookie fica como está.
     */
    public function unirCarrinhoDoCookie($idUsuario) {
        $token = Cookie::get(self::COOKIE_CARRINHO);
        if (!ModelCarrinho::isTokenValido($token) || $idUsuario === null) {
            return;
        }
        $chave = ModelCarrinho::getChavePorToken($token);
        $idUsuario = (int) $idUsuario;
        $persistencia = new PersistenciaCarrinho();
        $itens = $persistencia->getByDono($chave);
        if ($itens === null) {
            return;
        }

        $unida = false;
        for ($tentativa = 1; $tentativa <= 2 && !$unida; $tentativa++) {
            $unida = $this->emTransacao(function () use ($persistencia, $chave, $idUsuario, $itens) {
                return $this->unirItens($persistencia, $chave, $idUsuario, $itens);
            });
            if (!$unida && !Conexao::isDeadlock()) {
                break;
            }
        }
        if ($unida) {
            Cookie::remover(self::COOKIE_CARRINHO);
            return;
        }
        Log::erro("Não foi possível passar o carrinho do cookie para a conta do usuário " . $idUsuario . ".");
    }

    /**
     * Dentro da transação da união: trava as variações antes de qualquer leitura e junta item a item.
     */
    private function unirItens($persistencia, $chave, $idUsuario, $itensLidos) {
        $ids = [];
        foreach ($itensLidos as $item) {
            $ids[] = (int) $item->getIdVariacao();
        }
        $persistenciaVariacao = new PersistenciaVariacao();
        if ($persistenciaVariacao->bloquear($ids) === null) {
            return false;
        }
        // Relido já com a trava: uma união em paralelo (dois logins juntos) já apagou o que passou para a conta.
        $itens = $persistencia->carregarRelacionamentos($persistencia->getByDono($chave));
        if ($itens === null) {
            return false;
        }
        $total = $persistencia->contarPorDono($idUsuario);
        if ($total === null) {
            return false;
        }

        foreach ($itens as $item) {
            $disponivel = $item->getEstoqueDisponivel();
            $existente = $persistencia->getByDonoVariacao($idUsuario, $item->getIdVariacao());
            if ($existente === null && $persistencia->isErro()) {
                return false;
            }
            if ($existente !== null) {
                $nova = min((int) $existente->getQuantidade() + (int) $item->getQuantidade(), $disponivel);
                if ($nova > (int) $existente->getQuantidade()) {
                    $existente->setQuantidade($nova);
                    if (!$persistencia->altera($existente)) {
                        return false;
                    }
                }
                continue;
            }
            $quantidade = min((int) $item->getQuantidade(), $disponivel);
            if ($quantidade < 1 || $total >= ModelCarrinho::LIMITE_ITENS) {
                continue;
            }
            $novo = new ModelCarrinho();
            $novo->setIdUsuario($idUsuario);
            $novo->setIdVariacao((int) $item->getIdVariacao());
            $novo->setQuantidade($quantidade);
            if ($persistencia->insere($novo) === null && !$persistencia->isDuplicidade()) {
                return false;
            }
            $total++;
        }
        return $persistencia->removerPorDono($chave);
    }

    /**
     * A cada escrita o cookie do visitante volta a valer 30 dias; o cliente logado não usa cookie. O token só é conhecido
     * quando o carrinho acabou de nascer; nas demais escritas o próprio cookie é renovado.
     */
    private function renovarCookie($dono, $token = null) {
        if (is_int($dono)) {
            return;
        }
        if ($token === null) {
            $token = Cookie::get(self::COOKIE_CARRINHO);
        }
        Cookie::set(self::COOKIE_CARRINHO, $token, ModelCarrinho::MINUTOS_COOKIE * 60);
    }

    /** Lê o id da variação; registra erro no Validate se faltar ou for inválido. */
    /** Lê o id da variação; registra erro no Validate se faltar ou for inválido. */
    private function lerIdVariacao($validate) {
        $idVariacao = $this->getInteiro("id_variacao");
        if ($idVariacao === null || $idVariacao < 1) {
            $validate->addError("id_variacao", "Escolha a cor e o tamanho do produto.");
        }
        return $idVariacao;
    }

    /** Lê a quantidade (de 1 até o máximo de uma variação); registra erro se fora do limite. */
    /** Lê a quantidade (de 1 até o máximo de uma variação); registra erro se fora do limite. */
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
    private function incluir($dono, $variacao, $quantidade, $validate) {
        $estoque = $variacao->getDisponivel();
        $persistencia = new PersistenciaCarrinho();
        $item = $persistencia->getByDonoVariacao($dono, $variacao->getId());
        if ($item === null && $persistencia->isErro()) {
            return false;
        }

        if ($item === null) {
            $total = $persistencia->contarPorDono($dono);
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
            if (is_int($dono)) {
                $item->setIdUsuario($dono);
            } else {
                $item->setChave($dono);
            }
            $item->setIdVariacao((int) $variacao->getId());
            $item->setQuantidade($quantidade);
            if ($persistencia->insere($item) !== null) {
                return true;
            }
            if (!$persistencia->isDuplicidade()) {
                return false;
            }
            // Outra requisição incluiu o mesmo item agora: soma a quantidade a ele.
            $item = $persistencia->getByDonoVariacao($dono, $variacao->getId());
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

    /** Texto do aviso conforme o estoque restante (zero, uma ou várias unidades). */
    /** Texto do aviso conforme o estoque restante (zero, uma ou várias unidades). */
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

    /** Responde a lista atual do carrinho, com as promoções automáticas calculadas no servidor. */
    /** Responde a lista atual do carrinho, com as promoções automáticas calculadas no servidor. */
    private function responderItens($dono) {
        $persistencia = new PersistenciaCarrinho();
        $itens = $persistencia->carregarRelacionamentos($persistencia->getByDono($dono));
        if ($itens === null) {
            $this->responderErroInterno();
            return;
        }
        // Promoções automáticas (E53): o servidor calcula sobre os itens disponíveis; a lista leva o desconto de cada linha e o
        // meta o resumo (promoções aplicadas, total e frete grátis). Sem promoção vigente, tudo zerado.
        $disponiveis = [];
        foreach ($itens as $item) {
            if ($item->isDisponivel()) {
                $disponiveis[] = $item;
            }
        }
        $controllerPromocao = new ControllerPromocao();
        $desconto = $controllerPromocao->aplicar($disponiveis);
        if ($desconto === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($itens, HttpStatus::OK, $desconto);
    }

}
