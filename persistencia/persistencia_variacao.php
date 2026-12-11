<?php

namespace Persistencia;

use Model\ModelInventario;
use Model\ModelPedido;
use Model\ModelProduto;
use Model\ModelVariacao;
use Utils\Query;

/**
 * Persistência das variações (cor x tamanho) e do estoque dos produtos.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class PersistenciaVariacao extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelVariacao::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "variacao";
    }

    /** Mapeia as colunas da tabela para as propriedades do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_produto", "idProduto")->notNull()->foreignKey();
        $this->addColuna("id_cor", "idCor")->notNull()->foreignKey();
        $this->addColuna("id_tamanho", "idTamanho")->notNull()->foreignKey();
        $this->addColuna("quantidade")->notNull();
    }

    /**
     * Variações dos produtos informados agrupadas por produto (id do produto => lista), já com cor, tamanho e reservado
     * carregados; null se deu erro.
     */
    public function getAgrupadasPorProduto($idsProduto) {
        $mapa = [];
        if (empty($idsProduto)) {
            return $mapa;
        }

        $persistenciaCor = new PersistenciaCor();
        $persistenciaTamanho = new PersistenciaTamanho();
        $cores = $persistenciaCor->getMapaPorId();
        $tamanhos = $persistenciaTamanho->getMapaPorId();

        $parametros = $this->getParametrosIds($idsProduto);
        $sql = "SELECT * FROM variacao WHERE id_produto IN (" . implode(", ", array_keys($parametros)) . ")"
            . " ORDER BY id_produto, id_cor, id_tamanho";
        $variacoes = $this->getModelsBySql($sql, $parametros);
        if ($cores === null || $tamanhos === null || $variacoes === null || !$this->carregarReservado($variacoes)) {
            return null;
        }
        foreach ($variacoes as $variacao) {
            $this->carregarCorTamanho($variacao, $cores, $tamanhos);
            $mapa[(int) $variacao->getIdProduto()][] = $variacao;
        }
        return $mapa;
    }

    /**
     * Preenche o reservado ativo de cada variação com uma consulta agregada (sem N+1). Retorna false se deu erro.
     */
    public function carregarReservado($variacoes) {
        $ids = [];
        foreach ($variacoes as $variacao) {
            $ids[] = (int) $variacao->getId();
        }
        $persistenciaReserva = new PersistenciaReserva();
        $reservado = $persistenciaReserva->getReservadoPorVariacao($ids);
        if ($reservado === null) {
            return false;
        }
        foreach ($variacoes as $variacao) {
            $variacao->setReservado(0);
            if (isset($reservado[(int) $variacao->getId()])) {
                $variacao->setReservado($reservado[(int) $variacao->getId()]);
            }
        }
        return true;
    }

    /**
     * Trava as variações informadas até o fim da transação (FOR UPDATE), sempre em ordem crescente de id, para duas compras
     * com os mesmos itens não se travarem em ordens diferentes. Devolve as variações encontradas, ou null se deu erro.
     */
    public function bloquear($ids) {
        if (empty($ids)) {
            return [];
        }
        $lista = array_values(array_unique(array_map("intval", $ids)));
        sort($lista);
        $parametros = $this->getParametrosIds($lista);
        $sql = "SELECT * FROM variacao WHERE id IN (" . implode(", ", array_keys($parametros)) . ") ORDER BY id FOR UPDATE";
        return $this->getModelsBySql($sql, $parametros);
    }

    /**
     * Preenche cor e tamanho da variação a partir dos mapas id => model.
     */
    public function carregarCorTamanho($variacao, $cores, $tamanhos) {
        if (isset($cores[(int) $variacao->getIdCor()])) {
            $variacao->setCor($cores[(int) $variacao->getIdCor()]);
        }
        if (isset($tamanhos[(int) $variacao->getIdTamanho()])) {
            $variacao->setTamanho($tamanhos[(int) $variacao->getIdTamanho()]);
        }
        return $variacao;
    }

    /**
     * Busca a variação pelo id, ou null. Com $bloquear, trava a linha até o fim da transação (FOR UPDATE).
     */
    public function getById($id, $bloquear = false) {
        $sql = "SELECT * FROM variacao WHERE id = :id";
        if ($bloquear) {
            $sql .= " FOR UPDATE";
        }
        return $this->getModelBySql($sql, [":id" => (int) $id]);
    }

    /**
     * Retorna as variações do produto. Com $bloquear, trava as linhas (e a inclusão de novas) até o fim da transação.
     */
    public function getByProduto($idProduto, $bloquear = false) {
        $sql = "SELECT * FROM variacao WHERE id_produto = :id_produto ORDER BY id_cor, id_tamanho";
        if ($bloquear) {
            $sql .= " FOR UPDATE";
        }
        return $this->getModelsBySql($sql, [":id_produto" => (int) $idProduto]);
    }

    /**
     * Cria a variação com quantidade 0 se ainda não existir. Já trava a linha (inserida ou existente),
     * evitando chave duplicada quando duas entradas da mesma variação chegam juntas.
     */
    public function criarSeNaoExistir($idProduto, $idCor, $idTamanho) {
        $sql = "INSERT INTO variacao (id_produto, id_cor, id_tamanho, quantidade)"
            . " VALUES (:id_produto, :id_cor, :id_tamanho, 0) ON DUPLICATE KEY UPDATE id = id";
        $query = new Query();
        return $query->executeSql($sql, [
            ":id_produto" => (int) $idProduto,
            ":id_cor" => (int) $idCor,
            ":id_tamanho" => (int) $idTamanho
        ]);
    }

    /**
     * Busca a variação exata do produto na cor e no tamanho informados, ou null.
     * Com $bloquear, trava a linha até o fim da transação (SELECT ... FOR UPDATE), para movimentar estoque.
     */
    public function getByProdutoCorTamanho($idProduto, $idCor, $idTamanho, $bloquear = false) {
        $sql = "SELECT * FROM variacao WHERE id_produto = :id_produto AND id_cor = :id_cor AND id_tamanho = :id_tamanho ORDER BY id";
        if ($bloquear) {
            $sql .= " FOR UPDATE";
        }
        return $this->getModelBySql($sql, [
            ":id_produto" => (int) $idProduto,
            ":id_cor" => (int) $idCor,
            ":id_tamanho" => (int) $idTamanho
        ]);
    }

    /**
     * Relatório de estoque (E48) dos produtos não arquivados, numa consulta agregada: peças físicas, reservadas (reservas ativas de
     * pedidos aguardando, a mesma regra do disponível), disponíveis, valor a custo (só de quem tem custo), valor a preço de venda
     * (promocional se houver) e os produtos com estoque, com quantos estão sem custo. Valores em centavos; null se deu erro.
     */
    public function getInventario() {
        $sql = "SELECT COUNT(DISTINCT p.id) AS produtos, COUNT(DISTINCT CASE WHEN p.custo IS NULL THEN p.id END) AS sem_custo,"
            . " COALESCE(SUM(v.quantidade), 0) AS fisico, COALESCE(SUM(LEAST(v.quantidade, COALESCE(r.reservado, 0))), 0) AS reservado,"
            . " COALESCE(SUM(v.quantidade - LEAST(v.quantidade, COALESCE(r.reservado, 0))), 0) AS disponivel,"
            . " CAST(ROUND(COALESCE(SUM(v.quantidade * p.custo), 0) * 100) AS SIGNED) AS valor_custo,"
            . " CAST(ROUND(COALESCE(SUM(v.quantidade * CASE WHEN p.preco_promocional IS NOT NULL AND p.preco_promocional > 0"
            . " THEN p.preco_promocional ELSE p.preco END), 0) * 100) AS SIGNED) AS valor_venda"
            . " FROM variacao v INNER JOIN produto p ON p.id = v.id_produto"
            . " LEFT JOIN (SELECT rs.id_variacao, SUM(rs.quantidade) AS reservado FROM reserva rs INNER JOIN pedido pe ON pe.id = rs.id_pedido"
            . " WHERE rs.expira_em > NOW() AND pe.situacao = :aguardando GROUP BY rs.id_variacao) r ON r.id_variacao = v.id"
            . " WHERE p.status <> :arquivado AND v.quantidade > 0";
        $query = new Query();
        $linha = $query->fetch($sql, [":aguardando" => ModelPedido::SITUACAO_AGUARDANDO, ":arquivado" => ModelProduto::STATUS_ARQUIVADO]);
        if ($linha === null) {
            return null;
        }
        $inventario = new ModelInventario();
        $inventario->setProdutos($linha["produtos"])->setProdutosSemCusto($linha["sem_custo"]);
        $inventario->setFisico($linha["fisico"])->setReservado($linha["reservado"])->setDisponivel($linha["disponivel"]);
        $inventario->setValorCusto($linha["valor_custo"])->setValorVenda($linha["valor_venda"]);
        return $inventario;
    }

}
