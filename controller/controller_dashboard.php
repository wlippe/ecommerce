<?php

namespace Controller;

use Model\ModelPedido;
use Model\ModelResumo;
use Model\ModelVariacao;
use Persistencia\PersistenciaPedido;
use Persistencia\PersistenciaProduto;
use Utils\DateUtils;

/**
 * API da Visão geral do painel: totais, alertas de estoque e de pedidos e produtos recentes.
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
     * GET: pedidos pagos parados, com o envio ainda aguardando ou separando há mais de ModelPedido::DIAS_UTEIS_PARADO dias úteis
     * (segunda a sexta, sem feriados) desde o pagamento, do pago há mais tempo para o mais recente. A conta é por dia: só
     * entra quem foi pago antes do dia que fecha a contagem de DIAS_UTEIS_PARADO + 1 dias úteis para trás a partir de hoje
     * (DateUtils::getDiaUtilAtras), então pago na sexta só entra na quarta. Formato resumido do pedido.
     */
    public function pedidosParados() {
        $limite = DateUtils::getDiaUtilAtras(ModelPedido::DIAS_UTEIS_PARADO + 1);
        $persistencia = new PersistenciaPedido();
        $pedidos = $persistencia->getPagosParados($limite);
        $this->responderPedidosResumidos($pedidos);
    }

    /**
     * GET: pedidos com o estorno pendente (a devolver ao cliente), do mais antigo para o mais recente. Formato resumido.
     */
    public function estornosPendentes() {
        $persistencia = new PersistenciaPedido();
        $pedidos = $persistencia->getEstornosPendentes();
        $this->responderPedidosResumidos($pedidos);
    }

    /** Responde a lista de pedidos resumidos, ou 500 se a consulta falhou. */
    /** Responde a lista de pedidos resumidos, ou 500 se a consulta falhou. */
    private function responderPedidosResumidos($pedidos) {
        if ($pedidos === null) {
            $this->responderErroInterno();
            return;
        }
        foreach ($pedidos as $pedido) {
            $pedido->setResumido(true);
        }
        $this->responderSucesso($pedidos);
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
