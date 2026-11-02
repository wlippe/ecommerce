<?php

namespace Controller;

use Model\ModelProdutoVariacao;
use Model\ModelResumoPainel;
use Persistencia\PersistenciaProduto;

/**
 * API da Visão geral do painel: totais, alertas de estoque e produtos recentes.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ControllerDashboard extends ControllerPadrao {

    const LIMITE_RECENTES = 5;

    /**
     * GET: cards da Visão geral (por produto, pelo estoque total) e do Controle de estoque (por variação).
     */
    public function resumo() {
        $persistencia = new PersistenciaProduto();
        $produtos = $persistencia->carregarRelacionamentos($persistencia->getAllModels());

        $resumo = new ModelResumoPainel();
        $unidades = 0;
        $produtosBaixos = 0;
        $produtosSem = 0;
        $variacoesBaixas = 0;
        $variacoesSem = 0;
        foreach ($produtos as $produto) {
            $total = $produto->getEstoqueTotal();
            $unidades += $total;
            if ($total <= 0) {
                $produtosSem++;
            } else if ($total <= ModelProdutoVariacao::LIMITE_ESTOQUE_BAIXO) {
                $produtosBaixos++;
            }

            foreach ($produto->getVariacoes() as $variacao) {
                if ($variacao->isSemEstoque()) {
                    $variacoesSem++;
                } else if ($variacao->isEstoqueBaixo()) {
                    $variacoesBaixas++;
                }
            }
        }

        $resumo->setProdutos(count($produtos));
        $resumo->setUnidades($unidades);
        $resumo->setBaixo($produtosBaixos);
        $resumo->setSemEstoque($produtosSem);
        $resumo->setVariacoesBaixas($variacoesBaixas);
        $resumo->setVariacoesSem($variacoesSem);
        $this->responderSucesso($resumo);
    }

    /**
     * GET: todas as variações sem estoque ou com estoque baixo, da menor quantidade para a maior.
     * O front mostra as primeiras e usa o tamanho da lista como total.
     */
    public function alertas() {
        $persistencia = new PersistenciaProduto();
        $alertas = [];
        foreach ($persistencia->carregarRelacionamentos($persistencia->getAllModels()) as $produto) {
            foreach ($produto->getVariacoes() as $variacao) {
                if ($variacao->isSemEstoque() || $variacao->isEstoqueBaixo()) {
                    $alertas[] = $variacao;
                }
            }
        }
        usort($alertas, fn($a, $b) => (int) $a->getQuantidade() <=> (int) $b->getQuantidade());
        $this->responderSucesso($alertas);
    }

    /**
     * GET: últimos produtos cadastrados ou atualizados.
     */
    public function recentes() {
        $persistencia = new PersistenciaProduto();
        $this->responderSucesso($persistencia->carregarRelacionamentos($persistencia->getRecentes(self::LIMITE_RECENTES)));
    }

}
