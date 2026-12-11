<?php

namespace Controller;

use Model\ModelEstoque;
use Model\ModelFuncionalidade;
use Model\ModelVariacao;
use Persistencia\PersistenciaCor;
use Persistencia\PersistenciaEstoque;
use Persistencia\PersistenciaFuncionalidade;
use Persistencia\PersistenciaGrade;
use Persistencia\PersistenciaItem;
use Persistencia\PersistenciaProduto;
use Persistencia\PersistenciaReserva;
use Persistencia\PersistenciaTamanho;
use Persistencia\PersistenciaVariacao;
use Throwable;
use Utils\Ambiente;
use Utils\Conexao;
use Utils\HttpStatus;
use Utils\Log;
use Utils\Validate;

/**
 * API do controle de estoque: lista por variação e registro de movimentações (entrada, saída, ajuste).
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ControllerEstoque extends ControllerPadrao {

    const TAMANHO_REFERENCIA = 100;
    const TAMANHO_OBSERVACOES = 2000;
    const MENSAGEM_ERRO_MOVIMENTAR = "Não foi possível registrar a movimentação. Tente novamente.";
    const MENSAGEM_VENDIDA_ALTERAR = "Esta variação já foi vendida. Cadastre uma nova cor/tamanho em vez de alterar.";
    const MENSAGEM_VENDIDA_EXCLUIR = "Esta variação já foi vendida; zere o estoque por um ajuste.";
    const REMOCAO_ERRO = 0;
    const REMOCAO_FEITA = 1;
    const REMOCAO_VENDIDA = 2;

    // E51: e-mails de reposição gravados na transação da entrada, para enviar depois da resposta
    private $reposicoes = [];

    /**
     * GET: todas as variações, ordenadas por produto, cor e ordem do tamanho.
     */
    public function listar() {
        $persistencia = new PersistenciaProduto();
        $produtos = $persistencia->carregarRelacionamentos($persistencia->getAllModels());
        if ($produtos === null) {
            $this->responderErroInterno();
            return;
        }

        $variacoes = [];
        foreach ($produtos as $produto) {
            foreach ($produto->getVariacoes() as $variacao) {
                $variacoes[] = $variacao;
            }
        }

        usort($variacoes, function ($a, $b) {
            $comparacao = strcasecmp($a->getProduto()->getNome(), $b->getProduto()->getNome());
            if ($comparacao === 0) {
                $comparacao = strcasecmp($a->getCor()->getNome(), $b->getCor()->getNome());
            }
            if ($comparacao === 0) {
                $comparacao = (int) $a->getTamanho()->getOrdem() <=> (int) $b->getTamanho()->getOrdem();
            }
            return $comparacao;
        });
        $this->responderSucesso($variacoes);
    }

    /**
     * POST: id_variacao?, id_produto, cor, tamanho, tipo, quantidade, referencia e observacoes; com id_variacao corrige a própria variação (vendida ou reservada = 422).
     * Entrada e ajuste criam a variação se não existir; saída nunca deixa negativo e saída e ajuste nunca ficam abaixo do reservado.
     */
    public function movimentar() {
        $validate = new Validate();
        $movimentacao = $this->lerMovimentacao($validate);
        $idVariacao = $this->getInteiro("id_variacao");
        $idProduto = $this->getInteiro("id_produto");
        $nomeCor = $this->getTexto("cor");
        $nomeTamanho = $this->getTexto("tamanho");
        $validate->required("id_produto", $idProduto)->required("cor", $nomeCor)->required("tamanho", $nomeTamanho);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistenciaProduto = new PersistenciaProduto();
        $persistenciaCor = new PersistenciaCor();
        $persistenciaTamanho = new PersistenciaTamanho();
        $produto = $persistenciaProduto->getById($idProduto);
        $cor = $persistenciaCor->getByNome($nomeCor);
        $tamanho = $persistenciaTamanho->getByNome($nomeTamanho);
        if ($persistenciaProduto->isErro() || $persistenciaCor->isErro() || $persistenciaTamanho->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($produto === null) {
            $validate->addError("id_produto", "Selecione um produto cadastrado.");
        }
        if ($cor === null) {
            $validate->addError("cor", "Selecione uma cor cadastrada.");
        }
        if ($tamanho === null) {
            $validate->addError("tamanho", "Selecione um tamanho cadastrado.");
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $variacao = $this->aplicarMovimentacao($movimentacao, $idVariacao, $produto, $cor, $tamanho, $validate);
        if ($variacao === null) {
            if (!$validate->check()) {
                $this->responderErroValidacao($validate);
                return;
            }
            $this->responderErro(self::MENSAGEM_ERRO_MOVIMENTAR, HttpStatus::INTERNAL_SERVER_ERROR);
            return;
        }

        $variacao->setProduto($produto);
        $variacao->setCor($cor);
        $variacao->setTamanho($tamanho);
        $this->responderSucesso($variacao);

        // E51 (aviso de reposição): depois do commit e da resposta, envia os e-mails gravados na transação
        if (!empty($this->reposicoes)) {
            Ambiente::encerrarResposta();
            $controllerAviso = new ControllerAviso();
            $controllerAviso->enviarReposicoes($this->reposicoes);
        }
    }

    /**
     * POST: id da variação; exclui a linha do estoque e, em cascata no banco, o histórico de movimentações dela.
     * Variação com item de pedido ou reserva não sai (409).
     */
    public function remover() {
        $id = $this->getInteiro("id");
        if ($id === null) {
            $validate = new Validate();
            $validate->addError("id", "Informe a variação a excluir.");
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaVariacao();
        $variacao = $persistencia->getById($id);
        if ($variacao === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($variacao === null) {
            $this->responderNaoEncontrado("Variação não encontrada.");
            return;
        }

        $resultado = $this->apagarSemVenda($variacao);
        if ($resultado === self::REMOCAO_VENDIDA) {
            $this->responderErro(self::MENSAGEM_VENDIDA_EXCLUIR, HttpStatus::CONFLICT);
            return;
        }
        if ($resultado !== self::REMOCAO_FEITA) {
            $this->responderErro("Não foi possível excluir. Tente novamente.", HttpStatus::INTERNAL_SERVER_ERROR);
            return;
        }
        $this->responderSemConteudo();
    }

    /**
     * Numa transação: trava a variação (como o pedido faz), confere se há item de pedido ou reserva e só então apaga.
     * Devolve REMOCAO_FEITA, REMOCAO_VENDIDA ou REMOCAO_ERRO.
     */
    private function apagarSemVenda($variacao) {
        if (!Conexao::iniciarTransacao()) {
            return self::REMOCAO_ERRO;
        }

        try {
            $persistencia = new PersistenciaVariacao();
            $vendida = null;
            if ($persistencia->bloquear([$variacao->getId()]) !== null) {
                $vendida = $this->isVendida($variacao->getId());
            }
            if ($vendida === true) {
                Conexao::desfazerTransacao();
                return self::REMOCAO_VENDIDA;
            }
            if ($vendida === false && $persistencia->delete($variacao) && Conexao::confirmarTransacao()) {
                return self::REMOCAO_FEITA;
            }
        } catch (Throwable $ex) {
            Log::erro("Erro ao excluir variação", $ex);
        }

        Conexao::desfazerTransacao();
        return self::REMOCAO_ERRO;
    }

    /**
     * A variação tem item de pedido ou reserva (de qualquer situação)? null se deu erro no banco.
     */
    private function isVendida($idVariacao) {
        $persistenciaItem = new PersistenciaItem();
        $persistenciaReserva = new PersistenciaReserva();
        $itens = $persistenciaItem->contarPorVariacao($idVariacao);
        $reservas = $persistenciaReserva->contarPorVariacao($idVariacao);
        if ($itens === null || $reservas === null) {
            return null;
        }
        return $itens > 0 || $reservas > 0;
    }

    /**
     * Lê e valida tipo, quantidade, referência e observações; o usuário é o da sessão.
     */
    private function lerMovimentacao($validate) {
        $tipo = $this->getInteiro("tipo");
        if ($tipo === null) {
            $tipo = ModelEstoque::getTipoPorDescricao($this->getTexto("tipo"));
        }
        $quantidade = $this->getInteiro("quantidade");
        $referencia = $this->getTexto("referencia");
        $observacoes = $this->getTexto("observacoes");

        $movimentacao = new ModelEstoque();
        $movimentacao->setTipo($tipo);
        $movimentacao->setQuantidade($quantidade);
        $movimentacao->setReferencia($referencia);
        $movimentacao->setObservacoes($observacoes);
        $movimentacao->setIdUsuario($this->getIdUsuarioLogado());

        $validate->required("tipo", $tipo)->required("quantidade", $quantidade);
        if ($tipo !== null && !ModelEstoque::isTipoValido($tipo)) {
            $validate->addError("tipo", "Selecione entrada, saída ou ajuste de inventário.");
        }
        if ($tipo !== null && ModelEstoque::isTipoValido($tipo)) {
            $validate->minValor("quantidade", $quantidade, $movimentacao->getQuantidadeMinima());
            $validate->maxValor("quantidade", $quantidade, ModelVariacao::QUANTIDADE_MAXIMA);
        }
        $validate->max("referencia", $referencia, self::TAMANHO_REFERENCIA)->max("observacoes", $observacoes, self::TAMANHO_OBSERVACOES);
        return $movimentacao;
    }

    /**
     * Numa transação: trava a variação e a grade do tamanho (nesta ordem, como a alteração do produto), calcula o saldo, atualiza e grava o histórico.
     * Retorna a variação atualizada ou null (regra violada vai para o Validate; erro técnico, para o Log).
     */
    private function aplicarMovimentacao($movimentacao, $idVariacao, $produto, $cor, $tamanho, $validate) {
        if (!Conexao::iniciarTransacao()) {
            return null;
        }

        try {
            $persistenciaVariacao = new PersistenciaVariacao();
            $variacao = null;
            if ($idVariacao !== null) {
                $variacao = $this->corrigirVariacao($idVariacao, $produto, $cor, $tamanho, $persistenciaVariacao, $validate);
            } else {
                $criada = true;
                if (!$movimentacao->isSaida()) {
                    $criada = $persistenciaVariacao->criarSeNaoExistir($produto->getId(), $cor->getId(), $tamanho->getId());
                }
                if ($criada) {
                    $variacao = $persistenciaVariacao->getByProdutoCorTamanho($produto->getId(), $cor->getId(), $tamanho->getId(), true);
                }
                if ($criada && $variacao === null && !$persistenciaVariacao->isErro() && $movimentacao->isSaida()) {
                    $validate->addError("quantidade", "Este produto não tem estoque nesta cor e tamanho.");
                }
            }

            if ($variacao !== null) {
                $persistenciaGrade = new PersistenciaGrade();
                if (!$persistenciaGrade->isNaGrade($produto->getId(), $tamanho->getId(), true)) {
                    if ($persistenciaGrade->isErro()) {
                        $variacao = null;
                    } else {
                        $validate->addError("tamanho", "O tamanho " . $tamanho->getNome() . " não faz parte da grade deste produto.");
                    }
                }
            }

            if ($variacao !== null && $validate->check()) {
                $atual = (int) $variacao->getQuantidade();
                $saldo = $movimentacao->calcularSaldo($atual);
                if ($saldo < 0) {
                    $validate->addError("quantidade", "A saída (" . $movimentacao->getQuantidade() . ") é maior que o estoque atual ($atual).");
                }
                if ($saldo > ModelVariacao::QUANTIDADE_MAXIMA) {
                    $validate->addError("quantidade", "O estoque resultante passa do limite de " . ModelVariacao::QUANTIDADE_MAXIMA . " unidades.");
                }
            }

            // Reservas ativas de pedidos aguardando pagamento: saída e ajuste não deixam o físico abaixo delas.
            if ($variacao !== null && $validate->check()) {
                if (!$persistenciaVariacao->carregarReservado([$variacao])) {
                    $variacao = null;
                } else if (!$movimentacao->isEntrada() && $saldo < (int) $variacao->getReservado()) {
                    $validate->addError("quantidade", $this->getMensagemReservado($atual, (int) $variacao->getReservado()));
                }
            }

            if ($variacao !== null && $validate->check()) {
                $variacao->setQuantidade($saldo);
                $movimentacao->setIdVariacao($variacao->getId());
                $movimentacao->setSaldoResultante($saldo);
                $persistenciaEstoque = new PersistenciaEstoque();
                if ($persistenciaVariacao->altera($variacao) && $persistenciaEstoque->insere($movimentacao) !== null
                    && $this->avisarReposicao($movimentacao, $variacao, $atual, $saldo, $produto, $cor, $tamanho) && Conexao::confirmarTransacao()) {
                    return $variacao;
                }
                // Outra requisição gravou a mesma combinação depois da conferência do lápis: regra violada, não falha.
                if ($persistenciaVariacao->isDuplicidade()) {
                    $validate->addError("cor", "Já existe estoque deste produto na cor " . $cor->getNome() . " e tamanho " . $tamanho->getNome() . ". Ajuste aquela linha.");
                }
            }
        } catch (Throwable $ex) {
            Log::erro("Erro ao movimentar estoque", $ex);
        }

        Conexao::desfazerTransacao();
        return null;
    }

    /**
     * E51: dentro da transação, se entrada ou ajuste deixou a variação com disponível maior que zero, grava os e-mails dos avisos pendentes dela.
     * Devolve false se a gravação falhou (a movimentação é desfeita).
     */
    private function avisarReposicao($movimentacao, $variacao, $atual, $saldo, $produto, $cor, $tamanho) {
        // F03: com o aviso de reposição desligado nada é enviado (os pedidos pendentes ficam guardados)
        $funcionalidade = new PersistenciaFuncionalidade();
        if (!$funcionalidade->isAtiva(ModelFuncionalidade::CHAVE_REPOSICAO)) {
            return true;
        }
        $reservado = (int) $variacao->getReservado();
        if ($movimentacao->isSaida() || $saldo - $reservado <= 0) {
            return true;
        }
        $controllerAviso = new ControllerAviso();
        $notificacoes = $controllerAviso->reporEstoque($variacao, $produto, $cor, $tamanho);
        if ($notificacoes === null) {
            return false;
        }
        $this->reposicoes = $notificacoes;
        return true;
    }

    /**
     * Explica por que a saída ou o ajuste foi recusado: o físico não pode ficar abaixo das reservas ativas.
     */
    private function getMensagemReservado($atual, $reservado) {
        $livre = $atual - $reservado;
        if ($livre < 0) {
            $livre = 0;
        }
        $unidades = "unidades reservadas";
        if ($reservado === 1) {
            $unidades = "unidade reservada";
        }
        return "Há " . $reservado . " " . $unidades . " em pedidos aguardando pagamento: o estoque não pode ficar abaixo de "
            . $reservado . ". Livre para saída agora: " . $livre . ".";
    }

    /**
     * Edição pelo lápis: trava a variação pelo id e troca produto, cor e tamanho; variação vendida ou reservada não muda de identidade (D9).
     * Retorna null se não existe mais, se a identidade mudou com venda, se a combinação já existe (Validate) ou se deu erro no banco.
     */
    private function corrigirVariacao($idVariacao, $produto, $cor, $tamanho, $persistenciaVariacao, $validate) {
        $variacao = $persistenciaVariacao->getById($idVariacao, true);
        if ($variacao === null) {
            if (!$persistenciaVariacao->isErro()) {
                $validate->addError("id_variacao", "Esta variação não existe mais. Atualize a página.");
            }
            return null;
        }

        $mudou = (int) $variacao->getIdProduto() !== (int) $produto->getId() || (int) $variacao->getIdCor() !== (int) $cor->getId()
            || (int) $variacao->getIdTamanho() !== (int) $tamanho->getId();
        if ($mudou) {
            $vendida = $this->isVendida($variacao->getId());
            if ($vendida === null) {
                return null;
            }
            if ($vendida) {
                $validate->addError("id_variacao", self::MENSAGEM_VENDIDA_ALTERAR);
                return null;
            }
        }

        $existente = $persistenciaVariacao->getByProdutoCorTamanho($produto->getId(), $cor->getId(), $tamanho->getId(), true);
        if ($existente === null && $persistenciaVariacao->isErro()) {
            return null;
        }
        if ($existente !== null && (int) $existente->getId() !== (int) $variacao->getId()) {
            $validate->addError("cor", "Já existe estoque deste produto na cor " . $cor->getNome() . " e tamanho " . $tamanho->getNome() . ". Ajuste aquela linha.");
            return null;
        }

        $variacao->setIdProduto($produto->getId());
        $variacao->setIdCor($cor->getId());
        $variacao->setIdTamanho($tamanho->getId());
        return $variacao;
    }

}
