<?php

namespace Controller;

use Model\ModelResumo;
use Model\ModelVariacao;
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
     * Produtos arquivados ficam fora: saíram da loja e não precisam de reposição.
     */
    public function resumo() {
        $persistencia = new PersistenciaProduto();
        $produtos = $persistencia->carregarRelacionamentos($persistencia->getNaoArquivados());
        if ($produtos === null) {
            $this->responderErroInterno();
            return;
        }

        $resumo = new ModelResumo();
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
            } else if ($total <= ModelVariacao::LIMITE_ESTOQUE_BAIXO) {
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
     * O front mostra as primeiras e usa o tamanho da lista como total. Produtos arquivados não geram alerta.
     */
    public function alertas() {
        $persistencia = new PersistenciaProduto();
        $produtos = $persistencia->carregarRelacionamentos($persistencia->getNaoArquivados());
        if ($produtos === null) {
            $this->responderErroInterno();
            return;
        }

        $alertas = [];
        foreach ($produtos as $produto) {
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
        $produtos = $persistencia->carregarRelacionamentos($persistencia->getRecentes(self::LIMITE_RECENTES));
        if ($produtos === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($produtos);
    }

}
