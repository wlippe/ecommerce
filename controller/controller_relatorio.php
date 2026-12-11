<?php

namespace Controller;

use Model\ModelComparativo;
use Model\ModelFuncionalidade;
use Model\ModelPublico;
use Persistencia\PersistenciaDevolucao;
use Persistencia\PersistenciaFuncionalidade;
use Persistencia\PersistenciaItem;
use Persistencia\PersistenciaPedido;
use Persistencia\PersistenciaUsuario;
use Persistencia\PersistenciaVariacao;
use Utils\Csv;
use Utils\DateUtils;
use Utils\Dinheiro;
use Utils\Validate;

/**
 * API dos relatórios do painel (E48 e E49, só leitura, área "relatorios"): vendas, mais vendidos, estoque, financeiro, clientes, devoluções, categoria/cor/tamanho e comparativo, cada um com o
 * seu CSV. Pedido pago = pagamento aprovado, situação pago, revisão ou concluído, pela data do pagamento (pago_em), o mesmo
 * critério do total pago do cliente. Todas as contas saem de consultas agregadas no banco, em centavos.
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ControllerRelatorio extends ControllerPadrao {

    const LIMITE_DIAS = 366;
    const PADRAO_DIAS = 30;
    const TOP_VENDIDOS = 20;
    const MENSAGEM_DATA = "Informe a data no formato AAAA-MM-DD.";
    const MENSAGEM_PERIODO = "A data inicial não pode ser depois da final.";
    const MENSAGEM_LIMITE = "O período pode ter no máximo 366 dias.";

    private $de;
    private $ate;

    /**
     * GET ?de=&ate=: pedidos pagos, faturamento, ticket médio, peças e a série por dia (zero nos dias sem venda).
     */
    public function vendas() {
        if (!$this->lerPeriodo()) {
            return;
        }
        $persistencia = new PersistenciaPedido();
        $venda = $persistencia->getVenda($this->de, $this->ate);
        if ($venda === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($venda);
    }

    /**
     * GET ?de=&ate=: os 20 produtos que mais venderam no período (nome da fotografia do item), com peças e receita.
     */
    public function maisVendidos() {
        if (!$this->lerPeriodo()) {
            return;
        }
        $ranking = $this->buscarRanking();
        if ($ranking === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($ranking);
    }

    /**
     * GET: peças físicas, reservadas e disponíveis, valor a custo e a preço de venda (produtos não arquivados).
     */
    public function estoque() {
        $persistencia = new PersistenciaVariacao();
        $inventario = $persistencia->getInventario();
        if ($inventario === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($inventario);
    }

    /**
     * GET ?de=&ate=: recebido por meio de pagamento, descontos, frete, estornos e margem bruta com a cobertura de custo.
     */
    public function financeiro() {
        if (!$this->lerPeriodo()) {
            return;
        }
        $persistencia = new PersistenciaPedido();
        $financeiro = $persistencia->getFinanceiro($this->de, $this->ate);
        if ($financeiro === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($financeiro);
    }

    /**
     * GET ?de=&ate=&dias= (E49): clientes novos, compradores, recorrentes, inativos (sem compra nos últimos `dias`, de 30 a 365,
     * padrão 90) e os 10 que mais pagaram no período (nome e e-mail só para o painel; nunca CPF).
     */
    public function clientes() {
        $publico = $this->buscarPublico();
        if ($publico === null) {
            return;
        }
        $this->responderSucesso($publico);
    }

    /**
     * GET ?de=&ate= (E49): devoluções abertas no período, taxa sobre os pedidos pagos, por situação, motivos recentes e avaria
     * contra retorno ao estoque das concluídas.
     */
    public function devolucoes() {
        $retorno = $this->buscarRetorno();
        if ($retorno === null) {
            return;
        }
        $this->responderSucesso($retorno);
    }

    /**
     * GET ?de=&ate= (E49): peças e receita dos pedidos pagos por categoria, por cor e por tamanho.
     */
    public function segmentos() {
        $segmento = $this->buscarSegmento();
        if ($segmento === null) {
            return;
        }
        $this->responderSucesso($segmento);
    }

    /**
     * GET ?de=&ate= (E49): pedidos, faturamento, ticket médio, peças e clientes novos do período contra o anterior de mesmo
     * tamanho (termina na véspera de `de`), com a variação em % (null quando o anterior é 0).
     */
    public function comparativo() {
        $comparativo = $this->buscarComparativo();
        if ($comparativo === null) {
            return;
        }
        $this->responderSucesso($comparativo);
    }

    /**
     * GET ?bloco=... (+ de e ate, menos no estoque; dias nos clientes): o bloco em CSV para o Excel, como download.
     * Só agregados: nada de CPF ou endereço (o ranking de clientes leva nome e e-mail da conta).
     */
    public function csv() {
        $bloco = $this->getQueryTexto("bloco");
        if ($bloco === "clientes") {
            $this->csvClientes();
        } else if ($bloco === "devolucoes") {
            $this->csvDevolucoes();
        } else if ($bloco === "segmentos") {
            $this->csvSegmentos();
        } else if ($bloco === "comparativo") {
            $this->csvComparativo();
        } else if ($bloco === "vendas") {
            $this->csvVendas();
        } else if ($bloco === "mais-vendidos") {
            $this->csvMaisVendidos();
        } else if ($bloco === "estoque") {
            $this->csvEstoque();
        } else if ($bloco === "financeiro") {
            $this->csvFinanceiro();
        } else {
            $validate = new Validate();
            $validate->addError("bloco", "Escolha o relatório: vendas, mais-vendidos, estoque, financeiro, clientes, devolucoes, segmentos ou comparativo.");
            $this->responderErroValidacao($validate);
        }
    }

    /** Baixa o CSV do público: indicadores e ranking dos compradores. */
    private function csvClientes() {
        $publico = $this->buscarPublico();
        if ($publico === null) {
            return;
        }
        $csv = new Csv();
        $csv->adicionarLinha(["Indicador", "Valor"]);
        $csv->adicionarLinha(["Clientes novos (cadastros)", $publico->getNovos()]);
        $csv->adicionarLinha(["Compradores no período", $publico->getCompradores()]);
        $csv->adicionarLinha(["Compradores recorrentes", $publico->getRecorrentes()]);
        $csv->adicionarLinha(["Inativos (sem compra há " . $publico->getDias() . " dias)", $publico->getInativos()]);
        $csv->adicionarLinha([]);
        $csv->adicionarLinha(["Posição", "Cliente", "E-mail", "Pedidos", "Valor pago"]);
        $posicao = 0;
        foreach ($publico->getTop() as $comprador) {
            $posicao++;
            $csv->adicionarLinha([$posicao, $comprador->getNome(), $comprador->getEmail(), $comprador->getPedidos(), $this->reais($comprador->getValor())]);
        }
        $csv->enviar("clientes-" . $this->de . "-a-" . $this->ate . ".csv");
    }

    /** Baixa o CSV das devoluções do período (taxa, situações, motivos e retorno ao estoque). */
    private function csvDevolucoes() {
        $retorno = $this->buscarRetorno();
        if ($retorno === null) {
            return;
        }
        $csv = new Csv();
        $csv->adicionarLinha(["Indicador", "Valor"]);
        $csv->adicionarLinha(["Devoluções abertas no período", $retorno->getAbertas()]);
        $csv->adicionarLinha(["Pedidos pagos no período", $retorno->getPedidosPagos()]);
        $csv->adicionarLinha(["Taxa de devolução (%)", $retorno->getTaxa()]);
        foreach ($retorno->getSituacoes() as $grupo) {
            $csv->adicionarLinha(["Situação: " . $grupo->getNome(), $grupo->getQuantidade()]);
        }
        $csv->adicionarLinha(["Sem motivo informado", $retorno->getSemMotivo()]);
        $csv->adicionarLinha(["Concluídas (avaliadas)", $retorno->getAvaliadas()]);
        $csv->adicionarLinha(["Peças compradas nas avaliadas", $retorno->getComprado()]);
        $csv->adicionarLinha(["Peças que voltaram ao estoque", $retorno->getVoltaram()]);
        $csv->adicionarLinha(["Peças avariadas", $retorno->getAvariadas()]);
        $csv->adicionarLinha([]);
        $csv->adicionarLinha(["Data", "Situação", "Motivo (mais recentes)"]);
        foreach ($retorno->getMotivos() as $motivo) {
            $csv->adicionarLinha([DateUtils::paraExibicao($motivo->getData()), $motivo->getSituacaoDescricao(), $motivo->getTexto()]);
        }
        $csv->enviar("devolucoes-" . $this->de . "-a-" . $this->ate . ".csv");
    }

    /** Baixa o CSV de peças e receita por categoria, cor e tamanho. */
    private function csvSegmentos() {
        $segmento = $this->buscarSegmento();
        if ($segmento === null) {
            return;
        }
        $csv = new Csv();
        $csv->adicionarLinha(["Tipo", "Nome", "Peças", "Receita"]);
        if ($segmento->getCategorias() !== null) {
            $this->adicionarGrupos($csv, "Categoria", $segmento->getCategorias());
        }
        $this->adicionarGrupos($csv, "Cor", $segmento->getCores());
        $this->adicionarGrupos($csv, "Tamanho", $segmento->getTamanhos());
        $csv->enviar("segmentos-" . $this->de . "-a-" . $this->ate . ".csv");
    }

    /** Acrescenta ao CSV uma linha por grupo, com o tipo (categoria, cor ou tamanho) na frente. */
    private function adicionarGrupos($csv, $tipo, $grupos) {
        foreach ($grupos as $grupo) {
            $csv->adicionarLinha([$tipo, $grupo->getNome(), $grupo->getQuantidade(), $this->reais($grupo->getValor())]);
        }
    }

    /** Baixa o CSV do período contra o anterior de mesmo tamanho. */
    private function csvComparativo() {
        $comparativo = $this->buscarComparativo();
        if ($comparativo === null) {
            return;
        }
        $nomes = ["pedidos" => "Pedidos pagos", "faturamento" => "Faturamento", "ticketMedio" => "Ticket médio", "pecas" => "Peças vendidas", "novos" => "Clientes novos"];
        $csv = new Csv();
        $csv->adicionarLinha(["Indicador", $this->de . " a " . $this->ate, $comparativo->getDeAnterior() . " a " . $comparativo->getAteAnterior(), "Variação (%)"]);
        foreach ($comparativo->getIndicadores() as $indicador) {
            $csv->adicionarLinha([$nomes[$indicador["id"]], $indicador["atual"], $indicador["anterior"], $indicador["variacao"]]);
        }
        $csv->enviar("comparativo-" . $this->de . "-a-" . $this->ate . ".csv");
    }

    /**
     * Lê o período e os dias de inatividade e monta o relatório de clientes; responde 422 ou 500 e devolve null se não der.
     */
    private function buscarPublico() {
        if (!$this->lerPeriodo()) {
            return null;
        }
        $dias = $this->lerDias();
        if ($dias === null) {
            return null;
        }
        $persistencia = new PersistenciaPedido();
        $persistenciaUsuario = new PersistenciaUsuario();
        $publico = $persistencia->getPublico($this->de, $this->ate, $dias);
        $novos = $persistenciaUsuario->contarNovos($this->de, $this->ate);
        if ($publico === null || $novos === null) {
            $this->responderErroInterno();
            return null;
        }
        $publico->setNovos($novos);
        return $publico;
    }

    /** Lê o período e consulta as devoluções; responde 500 e devolve null se falhar. */
    private function buscarRetorno() {
        if (!$this->lerPeriodo()) {
            return null;
        }
        $persistencia = new PersistenciaPedido();
        $persistenciaDevolucao = new PersistenciaDevolucao();
        $retorno = $persistenciaDevolucao->getRetorno($this->de, $this->ate, $persistencia->getSqlPagos(), [":de" => $this->de, ":ate" => $this->ate]);
        if ($retorno === null) {
            $this->responderErroInterno();
        }
        return $retorno;
    }

    /** Lê o período e consulta as vendas por categoria, cor e tamanho; responde 500 e devolve null se falhar. */
    private function buscarSegmento() {
        if (!$this->lerPeriodo()) {
            return null;
        }
        $persistencia = new PersistenciaPedido();
        $persistenciaItem = new PersistenciaItem();
        $segmento = $persistenciaItem->getSegmento($persistencia->getSqlPagos(), [":de" => $this->de, ":ate" => $this->ate]);
        if ($segmento === null) {
            $this->responderErroInterno();
            return null;
        }
        $segmento->setDe($this->de)->setAte($this->ate);
        // F03: sem a funcionalidade "categorias" a quebra por categoria some (cor e tamanho continuam).
        $funcionalidade = new PersistenciaFuncionalidade();
        if (!$funcionalidade->isAtiva(ModelFuncionalidade::CHAVE_CATEGORIAS)) {
            $segmento->setCategorias(null);
        }
        return $segmento;
    }

    /**
     * O período atual contra o anterior de mesmo tamanho (termina na véspera de `de`): duas vezes o getVenda e os novos cadastros
     * de cada um, sem N+1.
     */
    private function buscarComparativo() {
        if (!$this->lerPeriodo()) {
            return null;
        }
        $ateAnterior = DateUtils::getDiaAtras(1, $this->de);
        $deAnterior = DateUtils::getDiaAtras(DateUtils::contarDias($this->de, $this->ate) - 1, $ateAnterior);
        $persistencia = new PersistenciaPedido();
        $persistenciaUsuario = new PersistenciaUsuario();
        $atual = $persistencia->getVenda($this->de, $this->ate);
        $anterior = $persistencia->getVenda($deAnterior, $ateAnterior);
        $novos = $persistenciaUsuario->contarNovos($this->de, $this->ate);
        $novosAnterior = $persistenciaUsuario->contarNovos($deAnterior, $ateAnterior);
        if ($atual === null || $anterior === null || $novos === null || $novosAnterior === null) {
            $this->responderErroInterno();
            return null;
        }
        $comparativo = new ModelComparativo();
        $comparativo->setPeriodo($this->de, $this->ate, $deAnterior, $ateAnterior)->setAtual($atual)->setAnterior($anterior);
        $comparativo->setNovos($novos)->setNovosAnterior($novosAnterior);
        return $comparativo;
    }

    /**
     * Lê `dias` (inativos): padrão 90; inteiro de 30 a 365, senão 422 e null.
     */
    private function lerDias() {
        $texto = $this->getQueryTexto("dias");
        if ($texto === null) {
            return ModelPublico::DIAS_PADRAO;
        }
        $dias = $this->getQueryInteiro("dias");
        if ($dias === null || $dias < ModelPublico::DIAS_MINIMO || $dias > ModelPublico::DIAS_MAXIMO) {
            $validate = new Validate();
            $validate->addError("dias", "Informe de " . ModelPublico::DIAS_MINIMO . " a " . ModelPublico::DIAS_MAXIMO . " dias.");
            $this->responderErroValidacao($validate);
            return null;
        }
        return $dias;
    }

    /** Baixa o CSV das vendas do período, dia a dia. */
    private function csvVendas() {
        if (!$this->lerPeriodo()) {
            return;
        }
        $persistencia = new PersistenciaPedido();
        $venda = $persistencia->getVenda($this->de, $this->ate);
        if ($venda === null) {
            $this->responderErroInterno();
            return;
        }
        $csv = new Csv();
        $csv->adicionarLinha(["Data", "Pedidos", "Faturamento", "Peças"]);
        foreach ($venda->getDias() as $dia) {
            $csv->adicionarLinha([$this->formatarDia($dia->getData()), $dia->getPedidos(), $this->reais($dia->getFaturamento()), $dia->getPecas()]);
        }
        $csv->adicionarLinha(["Total", $venda->getPedidos(), $this->reais($venda->getFaturamento()), $venda->getPecas()]);
        $csv->adicionarLinha(["Ticket médio", null, $this->reais($venda->getTicketMedio()), null]);
        $csv->enviar("vendas-" . $this->de . "-a-" . $this->ate . ".csv");
    }

    /** Baixa o CSV do ranking dos produtos mais vendidos. */
    private function csvMaisVendidos() {
        if (!$this->lerPeriodo()) {
            return;
        }
        $ranking = $this->buscarRanking();
        if ($ranking === null) {
            $this->responderErroInterno();
            return;
        }
        $csv = new Csv();
        $csv->adicionarLinha(["Posição", "Produto", "Peças", "Receita"]);
        $posicao = 0;
        foreach ($ranking as $linha) {
            $posicao++;
            $csv->adicionarLinha([$posicao, $linha->getProduto(), $linha->getPecas(), $this->reais($linha->getReceita())]);
        }
        $csv->enviar("mais-vendidos-" . $this->de . "-a-" . $this->ate . ".csv");
    }

    /** Baixa o CSV do inventário atual (sem período). */
    private function csvEstoque() {
        $persistencia = new PersistenciaVariacao();
        $inventario = $persistencia->getInventario();
        if ($inventario === null) {
            $this->responderErroInterno();
            return;
        }
        $csv = new Csv();
        $csv->adicionarLinha(["Indicador", "Valor"]);
        $csv->adicionarLinha(["Produtos com estoque", $inventario->getProdutos()]);
        $csv->adicionarLinha(["Produtos com estoque sem custo", $inventario->getProdutosSemCusto()]);
        $csv->adicionarLinha(["Peças físicas", $inventario->getFisico()]);
        $csv->adicionarLinha(["Peças reservadas", $inventario->getReservado()]);
        $csv->adicionarLinha(["Peças disponíveis", $inventario->getDisponivel()]);
        $csv->adicionarLinha(["Valor a custo (só de quem tem custo)", $this->reais($inventario->getValorCusto())]);
        $csv->adicionarLinha(["Valor a preço de venda", $this->reais($inventario->getValorVenda())]);
        $csv->enviar("estoque-" . DateUtils::currentDate() . ".csv");
    }

    /** Baixa o CSV do resumo financeiro: recebido, descontos, frete, estornos e margem. */
    private function csvFinanceiro() {
        if (!$this->lerPeriodo()) {
            return;
        }
        $persistencia = new PersistenciaPedido();
        $financeiro = $persistencia->getFinanceiro($this->de, $this->ate);
        if ($financeiro === null) {
            $this->responderErroInterno();
            return;
        }
        $csv = new Csv();
        $csv->adicionarLinha(["Indicador", "Pedidos", "Valor"]);
        $csv->adicionarLinha(["Recebido (total dos pedidos pagos)", $financeiro->getPedidos(), $this->reais($financeiro->getRecebido())]);
        foreach ($financeiro->getMeios() as $meio) {
            $csv->adicionarLinha(["Recebido em " . $meio->getNome(), $meio->getPedidos(), $this->reais($meio->getValor())]);
        }
        $csv->adicionarLinha(["Descontos de promoção", null, $this->reais($financeiro->getDescontoPromocao())]);
        if ($financeiro->getDescontoAutomatico() > 0) {
            $csv->adicionarLinha(["Descontos de promoções automáticas", null, $this->reais($financeiro->getDescontoAutomatico())]);
        }
        $csv->adicionarLinha(["Descontos de cupom", null, $this->reais($financeiro->getDescontoCupom())]);
        $csv->adicionarLinha(["Descontos do meio de pagamento", null, $this->reais($financeiro->getDescontoMeio())]);
        $csv->adicionarLinha(["Frete cobrado", null, $this->reais($financeiro->getFrete())]);
        $csv->adicionarLinha(["Estornos pendentes", $financeiro->getEstornosPendentes(), $this->reais($financeiro->getValorEstornosPendentes())]);
        $csv->adicionarLinha(["Estornos concluídos", $financeiro->getEstornados(), $this->reais($financeiro->getValorEstornados())]);
        $csv->adicionarLinha(["Receita dos itens", null, $this->reais($financeiro->getReceitaItens())]);
        $csv->adicionarLinha(["Receita dos itens com custo", null, $this->reais($financeiro->getReceitaComCusto())]);
        $csv->adicionarLinha(["Custo dos itens", null, $this->reais($financeiro->getCusto())]);
        $margem = $financeiro->getMargem();
        if ($margem !== null) {
            $margem = $this->reais($margem);
        }
        $csv->adicionarLinha(["Margem bruta", null, $margem]);
        $csv->adicionarLinha(["Margem bruta (%)", null, $financeiro->getMargemPercentual()]);
        $csv->adicionarLinha(["Cobertura de custo (% das peças)", null, $financeiro->getCobertura()]);
        $csv->enviar("financeiro-" . $this->de . "-a-" . $this->ate . ".csv");
    }

    /** Lê o período e consulta o ranking dos mais vendidos; responde 500 e devolve null se falhar. */
    private function buscarRanking() {
        $persistencia = new PersistenciaPedido();
        $persistenciaItem = new PersistenciaItem();
        return $persistenciaItem->getRanking($persistencia->getSqlPagos(), [":de" => $this->de, ":ate" => $this->ate], self::TOP_VENDIDOS);
    }

    /**
     * Lê o período da query (AAAA-MM-DD; sem datas vale os últimos 30 dias até hoje). Responde 422 e devolve false se uma data
     * é inválida, a inicial é depois da final ou passa de 366 dias.
     */
    private function lerPeriodo() {
        $validate = new Validate();
        $de = $this->lerData("de", $validate);
        $ate = $this->lerData("ate", $validate);
        if ($validate->check()) {
            if ($ate === null) {
                $ate = DateUtils::currentDate();
            }
            if ($de === null) {
                $de = DateUtils::getDiaAtras(self::PADRAO_DIAS - 1, $ate);
            }
            if ($de > $ate) {
                $validate->addError("ate", self::MENSAGEM_PERIODO);
            } else if (DateUtils::contarDias($de, $ate) > self::LIMITE_DIAS) {
                $validate->addError("ate", self::MENSAGEM_LIMITE);
            }
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return false;
        }
        $this->de = $de;
        $this->ate = $ate;
        return true;
    }

    /** Lê uma data da query; inválida registra erro no campo e devolve null. */
    private function lerData($nome, $validate) {
        $texto = $this->getQueryTexto($nome);
        if ($texto === null) {
            return null;
        }
        if (!DateUtils::isDataValida($texto)) {
            $validate->addError($nome, self::MENSAGEM_DATA);
            return null;
        }
        return $texto;
    }

    /** Converte centavos em reais (float) para o CSV. */
    private function reais($centavos) {
        return (float) Dinheiro::paraDecimal($centavos);
    }

    /** Converte AAAA-MM-DD em DD/MM/AAAA. */
    private function formatarDia($data) {
        return substr($data, 8, 2) . "/" . substr($data, 5, 2) . "/" . substr($data, 0, 4);
    }

}
