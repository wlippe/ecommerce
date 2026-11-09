<?php

namespace Persistencia;

use Model\ModelDevolucao;
use Model\ModelPedido;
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
    const ORDENS = [
        "numero" => "id",
        "data" => "criado_em",
        "comprador" => "nome",
        "total" => "total",
        "situacao" => "CASE WHEN situacao = 1 AND expira_em <= NOW() THEN 4 ELSE situacao END"
    ];

    public function getModelClass() {
        return ModelPedido::class;
    }

    public function getTable() {
        return "pedido";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_usuario", "idUsuario")->notNull()->foreignKey();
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
     * Pedidos do cliente, do mais novo para o mais antigo ([] se nenhum), ou null se deu erro.
     */
    public function getByUsuario($idUsuario) {
        $sql = "SELECT * FROM pedido WHERE id_usuario = :id_usuario ORDER BY criado_em DESC, id DESC";
        return $this->getModelsBySql($sql, [":id_usuario" => (int) $idUsuario]);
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
