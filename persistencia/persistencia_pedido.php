<?php

namespace Persistencia;

use Model\ModelComprador;
use Model\ModelDevolucao;
use Model\ModelDia;
use Model\ModelFinanceiro;
use Model\ModelMeio;
use Model\ModelPedido;
use Model\ModelPublico;
use Model\ModelUsuario;
use Model\ModelVenda;
use Utils\DateUtils;
use Utils\Query;

/**
 * Persistência dos pedidos. O pedido é gravado uma vez (insere) e nunca regravado inteiro: as situações mudam só por
 * transição condicional (transicionar: UPDATE das colunas de estado WHERE o estado ainda é o lido), nunca pelo altera.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class PersistenciaPedido extends PersistenciaPadrao {

    // Situação como o cliente vê: aguardando com o prazo vencido conta como expirado (mesma regra do ModelPedido).
    const SQL_VENCIDO = "situacao = 1 AND expira_em <= NOW()";

    // Ordenações da lista do painel: nome público (query "ordem") => expressão SQL. Só estas valem.
    // Filtro da lista por devolução ou troca (E45): situação e tipo da devolução; null = sem filtro.
    private $filtroDevolucaoSituacao = null;
    private $filtroDevolucaoTipo = null;

    const ORDENS = [
        "numero" => "id",
        "data" => "criado_em",
        "comprador" => "nome",
        "total" => "total",
        "situacao" => "CASE WHEN situacao = 1 AND expira_em <= NOW() THEN 4 ELSE situacao END"
    ];

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelPedido::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "pedido";
    }

    /** Mapeia as colunas da tabela para as propriedades do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_usuario", "idUsuario")->notNull()->foreignKey();
        $this->addColuna("id_original", "idOriginal")->foreignKey();
        $this->addColuna("situacao")->notNull();
        $this->addColuna("pagamento_situacao", "pagamentoSituacao")->notNull();
        $this->addColuna("envio_situacao", "envioSituacao");
        $this->addColuna("pagamento")->notNull();
        $this->addColuna("id_recebimento", "idRecebimento")->foreignKey();
        $this->addColuna("recebimento")->notNull();
        $this->addColuna("instrucoes");
        $this->addColuna("pix_titular", "pixTitular");
        $this->addColuna("pix_tipo", "pixTipo");
        $this->addColuna("pix_chave", "pixChave");
        $this->addColuna("pix_banco", "pixBanco");
        $this->addColuna("chave")->notNull();
        $this->addColuna("nome")->notNull();
        $this->addColuna("email")->notNull();
        $this->addColuna("telefone")->notNull();
        $this->addColuna("cpf")->notNull();
        $this->addColuna("cep");
        $this->addColuna("logradouro");
        $this->addColuna("numero");
        $this->addColuna("complemento");
        $this->addColuna("bairro");
        $this->addColuna("cidade");
        $this->addColuna("uf");
        $this->addColuna("id_transportadora", "idTransportadora")->foreignKey();
        $this->addColuna("transportadora")->notNull();
        $this->addColuna("servico")->notNull();
        $this->addColuna("prazo")->notNull();
        $this->addColuna("retirada")->notNull();
        $this->addColuna("local_retirada", "localRetirada");
        $this->addColuna("subtotal_bruto", "subtotalBruto")->notNull();
        $this->addColuna("desconto")->notNull();
        $this->addColuna("desconto_pagamento", "descontoPagamento")->notNull();
        $this->addColuna("cupom");
        $this->addColuna("cupom_desconto", "cupomDesconto")->notNull();
        $this->addColuna("cupom_frete", "cupomFrete")->notNull();
        $this->addColuna("promocao_desconto", "promocaoDesconto")->notNull();
        $this->addColuna("promocao_nome", "promocaoNome");
        $this->addColuna("promocao_frete", "promocaoFrete")->notNull();
        $this->addColuna("frete")->notNull();
        $this->addColuna("total")->notNull();
        $this->addColuna("expira_em", "expiraEm")->notNull();
        $this->addColuna("rastreio");
        $this->addColuna("nota_numero", "notaNumero");
        $this->addColuna("nota_chave", "notaChave");
        $this->addColuna("pago_em", "pagoEm");
        $this->addColuna("postado_em", "postadoEm");
        $this->addColuna("entregue_em", "entregueEm");
        $this->addColuna("cancelado_em", "canceladoEm");
        $this->addColuna("termos_versao", "termosVersao");
        $this->addColuna("privacidade_versao", "privacidadeVersao");
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
    }

    /**
     * Trava o pedido até o fim da transação (SELECT ... FOR UPDATE) e o devolve como está agora; null se não existe (confira
     * isErro). Toda transição trava o pedido primeiro e só depois as variações.
     */
    public function bloquear($id) {
        return $this->getModelBySql("SELECT * FROM pedido WHERE id = :id FOR UPDATE", [":id" => (int) $id]);
    }

    /**
     * Grava a transição: só as colunas de estado (situações, rastreio, nota e datas) com os valores de $novo, e só se o pedido
     * ainda estiver no estado lido em $atual (situação, pagamento e envio). Devolve as linhas encontradas (1 = mudou; 0 = o
     * pedido mudou antes) ou null se deu erro. A fotografia da compra nunca é regravada.
     */
    public function transicionar($atual, $novo) {
        $sql = "UPDATE pedido SET situacao = :situacao, pagamento_situacao = :pagamento, envio_situacao = :envio,"
            . " rastreio = :rastreio, nota_numero = :nota_numero, nota_chave = :nota_chave, pago_em = :pago_em,"
            . " postado_em = :postado_em, entregue_em = :entregue_em, cancelado_em = :cancelado_em"
            . " WHERE id = :id AND situacao = :situacao_lida AND pagamento_situacao = :pagamento_lido"
            . " AND envio_situacao <=> :envio_lido";
        $query = new Query();
        return $query->executeUpdate($sql, [
            ":situacao" => (int) $novo->getSituacao(),
            ":pagamento" => (int) $novo->getPagamentoSituacao(),
            ":envio" => $this->getInteiroOuNulo($novo->getEnvioSituacao()),
            ":rastreio" => $novo->getRastreio(),
            ":nota_numero" => $novo->getNotaNumero(),
            ":nota_chave" => $novo->getNotaChave(),
            ":pago_em" => $novo->getPagoEm(),
            ":postado_em" => $novo->getPostadoEm(),
            ":entregue_em" => $novo->getEntregueEm(),
            ":cancelado_em" => $novo->getCanceladoEm(),
            ":id" => (int) $atual->getId(),
            ":situacao_lida" => (int) $atual->getSituacao(),
            ":pagamento_lido" => (int) $atual->getPagamentoSituacao(),
            ":envio_lido" => $this->getInteiroOuNulo($atual->getEnvioSituacao())
        ]);
    }

    /** Converte para inteiro, mantendo null. */
    private function getInteiroOuNulo($valor) {
        if ($valor === null) {
            return null;
        }
        return (int) $valor;
    }

    /**
     * Existe pedido aguardando com o prazo vencido? Consulta barata, sem trava (índice situacao, expira_em); null se deu erro.
     */
    public function existeVencido() {
        $query = new Query();
        $linha = $query->fetch("SELECT id FROM pedido WHERE " . self::SQL_VENCIDO . " LIMIT 1");
        if ($linha === null && $query->isErro()) {
            return null;
        }
        return $linha !== null;
    }

    /**
     * Até $limite pedidos aguardando com o prazo vencido, em id crescente, travados (FOR UPDATE) até o fim da transação; a
     * leitura com trava vê o último estado gravado, então um pedido que outra requisição acabou de pagar já não vem (null se
     * deu erro). Os ids são lidos antes sem trava e travados pela chave primária, como nas ações do painel: travar pelo
     * índice de situação cruzava com a ação que muda a situação (deadlock).
     */
    public function bloquearVencidos($limite) {
        $query = new Query();
        $linhas = $query->fetchAll("SELECT id FROM pedido WHERE " . self::SQL_VENCIDO . " ORDER BY id LIMIT :limite", [":limite" => (int) $limite]);
        if ($linhas === null) {
            return null;
        }
        if (empty($linhas)) {
            return [];
        }
        $parametros = $this->getParametrosIds(array_column($linhas, "id"));
        $sql = "SELECT * FROM pedido WHERE id IN (" . implode(", ", array_keys($parametros)) . ") AND " . self::SQL_VENCIDO
            . " ORDER BY id FOR UPDATE";
        return $this->getModelsBySql($sql, $parametros);
    }

    /**
     * O pedido do cliente com a chave de idempotência informada, ou null (confira isErro).
     */
    public function getByUsuarioChave($idUsuario, $chave) {
        $sql = "SELECT * FROM pedido WHERE id_usuario = :id_usuario AND chave = :chave";
        return $this->getModelBySql($sql, [":id_usuario" => (int) $idUsuario, ":chave" => (string) $chave]);
    }

    /**
     * O pedido pelo id, só se for do cliente informado (pedido de outro cliente fica igual a inexistente); null se não
     * encontrou (confira isErro).
     */
    public function getByUsuarioId($idUsuario, $id) {
        $sql = "SELECT * FROM pedido WHERE id = :id AND id_usuario = :id_usuario";
        return $this->getModelBySql($sql, [":id" => (int) $id, ":id_usuario" => (int) $idUsuario]);
    }

    /**
     * Quantos pedidos do cliente ainda estão em andamento: aguardando dentro do prazo, pago (não concluído), em revisão, com estorno
     * pendente ou com devolução solicitada ou recebida. Quem tem algum não pode excluir a conta. null se deu erro.
     */
    public function contarEmAberto($idUsuario) {
        $sql = "SELECT COUNT(*) AS total FROM pedido p WHERE p.id_usuario = :id_usuario AND ("
            . "(p.situacao = :aguardando AND p.expira_em > NOW()) OR p.situacao IN (:pago, :revisao)"
            . " OR p.pagamento_situacao = :estorno"
            . " OR EXISTS (SELECT 1 FROM devolucao d WHERE d.id_pedido = p.id AND d.situacao IN (:solicitada, :recebida)))";
        $query = new Query();
        $linha = $query->fetch($sql, [
            ":id_usuario" => (int) $idUsuario,
            ":aguardando" => ModelPedido::SITUACAO_AGUARDANDO,
            ":pago" => ModelPedido::SITUACAO_PAGO,
            ":revisao" => ModelPedido::SITUACAO_REVISAO,
            ":estorno" => ModelPedido::PAGAMENTO_ESTORNO_PENDENTE,
            ":solicitada" => ModelDevolucao::SITUACAO_SOLICITADA,
            ":recebida" => ModelDevolucao::SITUACAO_RECEBIDA
        ]);
        if ($linha === null) {
            return null;
        }
        return (int) $linha["total"];
    }

    /**
     * Compras do cliente para o cupom de primeira compra (E52): pedidos pagos, em revisão, concluídos ou aguardando dentro do
     * prazo; cancelados, expirados e pedidos de troca não contam. null se deu erro.
     */
    public function contarCompras($idUsuario, $travar = false) {
        $sql = "SELECT COUNT(*) AS total FROM pedido p WHERE p.id_usuario = :id_usuario AND p.id_original IS NULL AND ("
            . "p.situacao IN (:pago, :revisao, :concluido) OR (p.situacao = :aguardando AND p.expira_em > NOW()))";
        if ($travar) {
            $sql .= " FOR UPDATE";
        }
        $query = new Query();
        $linha = $query->fetch($sql, [
            ":id_usuario" => (int) $idUsuario,
            ":pago" => ModelPedido::SITUACAO_PAGO,
            ":revisao" => ModelPedido::SITUACAO_REVISAO,
            ":concluido" => ModelPedido::SITUACAO_CONCLUIDO,
            ":aguardando" => ModelPedido::SITUACAO_AGUARDANDO
        ]);
        if ($linha === null) {
            return null;
        }
        return (int) $linha["total"];
    }

    /**
     * Pedidos do cliente, do mais novo para o mais antigo ([] se nenhum), ou null se deu erro.
     */
    public function getByUsuario($idUsuario) {
        $sql = "SELECT * FROM pedido WHERE id_usuario = :id_usuario ORDER BY criado_em DESC, id DESC";
        return $this->getModelsBySql($sql, [":id_usuario" => (int) $idUsuario]);
    }

    /**
     * Filtra a lista do painel pela devolução ou troca do pedido: situação (ModelDevolucao::SITUACAO_*) e tipo
     * (ModelDevolucao::TIPO_*); null não filtra. Vale nas consultas desta instância que usam os filtros da lista.
     */
    public function filtrarDevolucao($situacao, $tipo) {
        $this->filtroDevolucaoSituacao = $situacao;
        $this->filtroDevolucaoTipo = $tipo;
        return $this;
    }

    /**
     * O pedido de troca do pedido original (E45), ou null se não há (confira isErro).
     */
    public function getByOriginal($idOriginal) {
        return $this->getModelBySql("SELECT * FROM pedido WHERE id_original = :id_original", [":id_original" => (int) $idOriginal]);
    }

    /**
     * Uma página de pedidos do painel, da mais nova para a mais antiga (ou na ordem da Pagina), com a busca (número exato,
     * nome ou e-mail do comprador) e os filtros opcionais: situacao (ModelPedido::SITUACAO_*, com o expirado calculado),
     * de e ate (datas "Y-m-d" da criação, ate inclusive) e devolucao (true: só pedidos com devolução solicitada ou recebida). Preenche o total da Pagina com um COUNT à parte; [] se nenhum,
     * null se deu erro.
     */
    public function getPagina($situacao, $de, $ate, $devolucao, $pagina) {
        $pagina->setTotal(0);
        $parametros = [];
        $where = $this->getSqlFiltros($situacao, $de, $ate, $devolucao, $pagina->getBusca(), $parametros);

        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM pedido" . $where, $parametros);
        if ($linha === null) {
            return null;
        }
        $pagina->setTotal($linha["total"]);

        $sql = "SELECT * FROM pedido" . $where
            . $this->getSqlOrdem($pagina, self::ORDENS, "criado_em DESC, id DESC", "id DESC")
            . $this->getSqlLimite();
        return $this->getModelsBySql($sql, $parametros + $this->getParametrosLimite($pagina));
    }

    /**
     * Quantos pedidos os mesmos filtros da lista do painel encontram (para limitar a exportação); null se deu erro.
     */
    public function contarFiltrados($situacao, $de, $ate, $devolucao, $busca) {
        $parametros = [];
        $where = $this->getSqlFiltros($situacao, $de, $ate, $devolucao, $busca, $parametros);
        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM pedido" . $where, $parametros);
        if ($linha === null) {
            return null;
        }
        return (int) $linha["total"];
    }

    /**
     * Todos os pedidos dos filtros da lista do painel, sem paginação, na ordem da Pagina (só ordem, busca e direção valem);
     * [] se nenhum, null se deu erro. Quem chama confere o tamanho antes com contarFiltrados.
     */
    public function getFiltrados($situacao, $de, $ate, $devolucao, $pagina) {
        $parametros = [];
        $where = $this->getSqlFiltros($situacao, $de, $ate, $devolucao, $pagina->getBusca(), $parametros);
        $sql = "SELECT * FROM pedido" . $where . $this->getSqlOrdem($pagina, self::ORDENS, "criado_em DESC, id DESC", "id DESC");
        return $this->getModelsBySql($sql, $parametros);
    }

    /**
     * Pedidos pagos que seguem com o envio aguardando ou separando e foram pagos antes do dia $limite ("Y-m-d" às 00:00; ver
     * DateUtils::getDiaUtilAtras), do pago há mais tempo para o mais recente; null se deu erro.
     */
    public function getPagosParados($limite) {
        $sql = "SELECT * FROM pedido WHERE situacao = :situacao AND pagamento_situacao = :pagamento"
            . " AND envio_situacao IN (:aguardando, :separando) AND pago_em IS NOT NULL AND pago_em < :limite"
            . " ORDER BY pago_em, id";
        return $this->getModelsBySql($sql, [
            ":situacao" => ModelPedido::SITUACAO_PAGO,
            ":pagamento" => ModelPedido::PAGAMENTO_APROVADO,
            ":aguardando" => ModelPedido::ENVIO_AGUARDANDO,
            ":separando" => ModelPedido::ENVIO_SEPARANDO,
            ":limite" => $limite
        ]);
    }

    /**
     * Pedidos com o estorno pendente (a devolver ao cliente), do mais antigo para o mais recente; null se deu erro.
     */
    public function getEstornosPendentes() {
        $sql = "SELECT * FROM pedido WHERE pagamento_situacao = :pagamento ORDER BY atualizado_em, id";
        return $this->getModelsBySql($sql, [":pagamento" => ModelPedido::PAGAMENTO_ESTORNO_PENDENTE]);
    }

    /**
     * Cláusula WHERE da lista do painel (vazia sem filtro) e, por referência, os parâmetros dela; no SQL só entram constantes.
     */
    private function getSqlFiltros($situacao, $de, $ate, $devolucao, $busca, &$parametros) {
        $condicoes = [];
        if ($situacao !== null) {
            $condicoes[] = $this->getSqlSituacao($situacao);
            $parametros[":situacao"] = (int) $situacao;
        }
        if ($de !== null) {
            $condicoes[] = "criado_em >= :de";
            $parametros[":de"] = $de;
        }
        if ($ate !== null) {
            $condicoes[] = "criado_em < DATE_ADD(:ate, INTERVAL 1 DAY)";
            $parametros[":ate"] = $ate;
        }
        if ($devolucao) {
            $condicoes[] = "EXISTS (SELECT 1 FROM devolucao WHERE devolucao.id_pedido = pedido.id AND devolucao.situacao IN (:devolucao_solicitada, :devolucao_recebida))";
            $parametros[":devolucao_solicitada"] = ModelDevolucao::SITUACAO_SOLICITADA;
            $parametros[":devolucao_recebida"] = ModelDevolucao::SITUACAO_RECEBIDA;
        }
        if ($this->filtroDevolucaoSituacao !== null) {
            $condicoes[] = "EXISTS (SELECT 1 FROM devolucao WHERE devolucao.id_pedido = pedido.id AND devolucao.situacao = :filtro_devolucao_situacao)";
            $parametros[":filtro_devolucao_situacao"] = (int) $this->filtroDevolucaoSituacao;
        }
        if ($this->filtroDevolucaoTipo !== null) {
            $condicoes[] = "EXISTS (SELECT 1 FROM devolucao WHERE devolucao.id_pedido = pedido.id AND devolucao.tipo = :filtro_devolucao_tipo)";
            $parametros[":filtro_devolucao_tipo"] = (int) $this->filtroDevolucaoTipo;
        }
        if ($busca !== null) {
            $condicoes[] = "(nome LIKE :busca1 OR email LIKE :busca2 OR id = :idPedido)";
            $termo = $this->getTermoLike($busca);
            $parametros[":busca1"] = $termo;
            $parametros[":busca2"] = $termo;
            $idPedido = null;
            if (ctype_digit($busca) && strlen($busca) <= 9) {
                $idPedido = (int) $busca;
            }
            $parametros[":idPedido"] = $idPedido;
        }
        if (empty($condicoes)) {
            return "";
        }
        return " WHERE " . implode(" AND ", $condicoes);
    }

    /**
     * Condição dos pedidos pagos no período dos relatórios (E48), com o alias "p" e os parâmetros :de e :ate: pagamento aprovado,
     * situação pago, revisão ou concluído (o mesmo critério do total pago do cliente) e data do pagamento (pago_em) de :de até o
     * fim do dia :ate. Cancelado, expirado, estorno pendente e estornado ficam fora.
     */
    public function getSqlPagos() {
        return $this->getSqlPagosSemPeriodo() . " AND p.pago_em >= :de AND p.pago_em < DATE_ADD(:ate, INTERVAL 1 DAY)";
    }

    /**
     * O mesmo critério de pedido pago (alias "p") sem o período, para quem compara as datas por conta própria (clientes).
     */
    public function getSqlPagosSemPeriodo() {
        return "p.pagamento_situacao = " . ModelPedido::PAGAMENTO_APROVADO
            . " AND p.situacao IN (" . ModelPedido::SITUACAO_PAGO . ", " . ModelPedido::SITUACAO_REVISAO . ", " . ModelPedido::SITUACAO_CONCLUIDO . ")"
            . " AND p.pago_em IS NOT NULL";
    }

    /**
     * Relatório de vendas do período (datas "AAAA-MM-DD" válidas): totais e uma linha por dia, com zero nos dias sem venda;
     * duas consultas agregadas (pedidos e peças). Null se deu erro.
     */
    public function getVenda($de, $ate) {
        $parametros = [":de" => $de, ":ate" => $ate];
        $query = new Query();
        $linhasPedidos = $query->fetchAll("SELECT DATE(p.pago_em) AS dia, COUNT(*) AS pedidos, CAST(ROUND(SUM(p.total) * 100) AS SIGNED) AS faturamento"
            . " FROM pedido p WHERE " . $this->getSqlPagos() . " GROUP BY DATE(p.pago_em)", $parametros);
        $linhasPecas = $query->fetchAll("SELECT DATE(p.pago_em) AS dia, SUM(i.quantidade) AS pecas"
            . " FROM pedido p INNER JOIN item i ON i.id_pedido = p.id WHERE " . $this->getSqlPagos() . " GROUP BY DATE(p.pago_em)", $parametros);
        if ($linhasPedidos === null || $linhasPecas === null) {
            return null;
        }

        $mapa = [];
        foreach (DateUtils::getDias($de, $ate) as $data) {
            $dia = new ModelDia();
            $dia->setData($data);
            $mapa[$data] = $dia;
        }
        $venda = new ModelVenda();
        foreach ($linhasPedidos as $linha) {
            $mapa[$linha["dia"]]->setPedidos($linha["pedidos"])->setFaturamento($linha["faturamento"]);
            $venda->setPedidos($venda->getPedidos() + (int) $linha["pedidos"]);
            $venda->setFaturamento($venda->getFaturamento() + (int) $linha["faturamento"]);
        }
        foreach ($linhasPecas as $linha) {
            $mapa[$linha["dia"]]->setPecas($linha["pecas"]);
            $venda->setPecas($venda->getPecas() + (int) $linha["pecas"]);
        }
        $venda->setDe($de)->setAte($ate)->setDias(array_values($mapa));
        return $venda;
    }

    /**
     * Relatório financeiro do período (datas "AAAA-MM-DD" válidas): recebido e descontos por consulta agregada dos pedidos pagos,
     * recebido por meio (tipo e nome da fotografia), estornos e a margem dos itens (PersistenciaItem::preencherMargem). Os
     * estornos são os pedidos com pagamento em estorno pendente ou estornado cuja data (cancelado_em, ou atualizado_em se não
     * foi cancelado, como na devolução) cai no período; a data muda quando o estorno pendente é confirmado. Null se deu erro.
     */
    public function getFinanceiro($de, $ate) {
        $parametros = [":de" => $de, ":ate" => $ate];
        $query = new Query();
        $totais = $query->fetch("SELECT COUNT(*) AS pedidos, CAST(ROUND(COALESCE(SUM(p.total), 0) * 100) AS SIGNED) AS recebido,"
            . " CAST(ROUND(COALESCE(SUM(p.desconto), 0) * 100) AS SIGNED) AS desconto_promocao,"
            . " CAST(ROUND(COALESCE(SUM(p.desconto_pagamento), 0) * 100) AS SIGNED) AS desconto_meio,"
            . " CAST(ROUND(COALESCE(SUM(p.cupom_desconto), 0) * 100) AS SIGNED) AS desconto_cupom,"
            . " CAST(ROUND(COALESCE(SUM(p.promocao_desconto), 0) * 100) AS SIGNED) AS desconto_automatico,"
            . " CAST(ROUND(COALESCE(SUM(p.frete), 0) * 100) AS SIGNED) AS frete"
            . " FROM pedido p WHERE " . $this->getSqlPagos(), $parametros);
        $meios = $query->fetchAll("SELECT p.pagamento AS tipo, p.recebimento AS nome, COUNT(*) AS pedidos,"
            . " CAST(ROUND(SUM(p.total) * 100) AS SIGNED) AS valor"
            . " FROM pedido p WHERE " . $this->getSqlPagos() . " GROUP BY p.pagamento, p.recebimento ORDER BY valor DESC, p.recebimento", $parametros);
        $estornos = $query->fetchAll("SELECT p.pagamento_situacao AS situacao, COUNT(*) AS pedidos,"
            . " CAST(ROUND(SUM(p.total) * 100) AS SIGNED) AS valor FROM pedido p"
            . " WHERE p.pagamento_situacao IN (" . ModelPedido::PAGAMENTO_ESTORNO_PENDENTE . ", " . ModelPedido::PAGAMENTO_ESTORNADO . ")"
            . " AND COALESCE(p.cancelado_em, p.atualizado_em) >= :de AND COALESCE(p.cancelado_em, p.atualizado_em) < DATE_ADD(:ate, INTERVAL 1 DAY)"
            . " GROUP BY p.pagamento_situacao", $parametros);
        if ($totais === null || $meios === null || $estornos === null) {
            return null;
        }

        $financeiro = new ModelFinanceiro();
        $financeiro->setDe($de)->setAte($ate)->setPedidos($totais["pedidos"])->setRecebido($totais["recebido"]);
        $financeiro->setDescontoPromocao($totais["desconto_promocao"])->setDescontoMeio($totais["desconto_meio"])->setFrete($totais["frete"]);
        $financeiro->setDescontoCupom($totais["desconto_cupom"])->setDescontoAutomatico($totais["desconto_automatico"]);
        $lista = [];
        foreach ($meios as $linha) {
            $meio = new ModelMeio();
            $meio->setTipo($linha["tipo"])->setNome($linha["nome"])->setPedidos($linha["pedidos"])->setValor($linha["valor"]);
            $lista[] = $meio;
        }
        $financeiro->setMeios($lista);
        foreach ($estornos as $linha) {
            if ((int) $linha["situacao"] === ModelPedido::PAGAMENTO_ESTORNO_PENDENTE) {
                $financeiro->setEstornosPendentes($linha["pedidos"])->setValorEstornosPendentes($linha["valor"]);
            } else {
                $financeiro->setEstornados($linha["pedidos"])->setValorEstornados($linha["valor"]);
            }
        }

        $persistenciaItem = new PersistenciaItem();
        if (!$persistenciaItem->preencherMargem($financeiro, $this->getSqlPagos(), $parametros)) {
            return null;
        }
        return $financeiro;
    }

    /**
     * Relatório de clientes do período (datas "AAAA-MM-DD" válidas, $dias de 30 a 365): compradores (pedido pago no período),
     * recorrentes (compradores com pedido pago antes do período), inativos (clientes não excluídos que já compraram até o fim
     * do período e não compraram nos $dias dias que o terminam) e os 10 que mais pagaram. Consultas agregadas; null se deu erro.
     * Os novos cadastros ficam em PersistenciaUsuario::contarNovos.
     */
    public function getPublico($de, $ate, $dias) {
        $pagos = $this->getSqlPagosSemPeriodo();
        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS compradores, COALESCE(SUM(t.recorrente), 0) AS recorrentes FROM ("
            . "SELECT p.id_usuario, (MIN(p.pago_em) < :de_antes) AS recorrente FROM pedido p WHERE " . $pagos
            . " AND p.pago_em < DATE_ADD(:ate, INTERVAL 1 DAY) GROUP BY p.id_usuario HAVING MAX(p.pago_em) >= :de) t",
            [":de_antes" => $de, ":ate" => $ate, ":de" => $de]);
        $inativos = $query->fetch("SELECT COUNT(*) AS inativos FROM ("
            . "SELECT p.id_usuario FROM pedido p INNER JOIN usuario u ON u.id = p.id_usuario WHERE " . $pagos
            . " AND u.tipo = :tipo AND u.excluido_em IS NULL AND p.pago_em < DATE_ADD(:ate, INTERVAL 1 DAY)"
            . " GROUP BY p.id_usuario HAVING MAX(p.pago_em) < :limite) t",
            [":tipo" => ModelUsuario::TIPO_CLIENTE, ":ate" => $ate, ":limite" => DateUtils::getDiaAtras($dias - 1, $ate)]);
        $top = $query->fetchAll("SELECT u.nome, u.email, COUNT(*) AS pedidos, CAST(ROUND(SUM(p.total) * 100) AS SIGNED) AS valor"
            . " FROM pedido p INNER JOIN usuario u ON u.id = p.id_usuario WHERE " . $this->getSqlPagos()
            . " GROUP BY u.id ORDER BY valor DESC, u.id LIMIT 10", [":de" => $de, ":ate" => $ate]);
        if ($linha === null || $inativos === null || $top === null) {
            return null;
        }

        $lista = [];
        foreach ($top as $registro) {
            $comprador = new ModelComprador();
            $comprador->setNome($registro["nome"])->setEmail($registro["email"])->setPedidos($registro["pedidos"])->setValor($registro["valor"]);
            $lista[] = $comprador;
        }
        $publico = new ModelPublico();
        $publico->setDe($de)->setAte($ate)->setDias($dias)->setCompradores($linha["compradores"])->setRecorrentes($linha["recorrentes"]);
        $publico->setInativos($inativos["inativos"])->setTop($lista);
        return $publico;
    }

    /**
     * Condição da situação pedida; aguardando exclui os vencidos e expirado inclui os vencidos (e os gravados como expirado).
     * O valor vai por parâmetro (:situacao); no SQL só entram constantes.
     */
    private function getSqlSituacao($situacao) {
        if ((int) $situacao === ModelPedido::SITUACAO_AGUARDANDO) {
            return "(situacao = :situacao AND expira_em > NOW())";
        }
        if ((int) $situacao === ModelPedido::SITUACAO_EXPIRADO) {
            return "(situacao = :situacao OR (" . self::SQL_VENCIDO . "))";
        }
        return "situacao = :situacao";
    }

    /**
     * Preenche a devolução de cada pedido (null: o pedido não tem) com uma consulta só. Devolve null se a lista veio null ou se
     * deu erro no banco.
     */
    public function carregarDevolucoes($pedidos) {
        if ($pedidos === null) {
            return null;
        }
        $ids = [];
        foreach ($pedidos as $pedido) {
            $ids[] = (int) $pedido->getId();
        }
        $persistenciaDevolucao = new PersistenciaDevolucao();
        $devolucoes = $persistenciaDevolucao->getMapaPorPedidos($ids);
        if ($devolucoes === null) {
            return null;
        }
        foreach ($pedidos as $pedido) {
            $pedido->setDevolucao(null);
            if (isset($devolucoes[(int) $pedido->getId()])) {
                $pedido->setDevolucao($devolucoes[(int) $pedido->getId()]);
            }
        }
        return $pedidos;
    }

    /**
     * Preenche os itens de cada pedido com uma consulta só. Devolve null se a lista veio null ou se deu erro no banco.
     */
    public function carregarItens($pedidos) {
        if ($pedidos === null) {
            return null;
        }
        $ids = [];
        foreach ($pedidos as $pedido) {
            $ids[] = (int) $pedido->getId();
        }
        $persistenciaItem = new PersistenciaItem();
        $itens = $persistenciaItem->getAgrupadosPorPedido($ids);
        if ($itens === null) {
            return null;
        }
        foreach ($pedidos as $pedido) {
            $pedido->setItens([]);
            if (isset($itens[(int) $pedido->getId()])) {
                $pedido->setItens($itens[(int) $pedido->getId()]);
            }
        }
        return $pedidos;
    }

}
