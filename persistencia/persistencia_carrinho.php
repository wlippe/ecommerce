<?php

namespace Persistencia;

use Model\ModelCarrinho;
use Utils\Query;

/**
 * Persistência dos itens do carrinho do visitante (uma linha por variação, identificadas pela chave do cookie).
 * @author Walter Felipe Bachmann
 * @since 07/11/2026
 */
class PersistenciaCarrinho extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelCarrinho::class;
    }

    public function getTable() {
        return "carrinho";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("chave")->notNull();
        $this->addColuna("id_variacao", "idVariacao")->notNull()->foreignKey();
        $this->addColuna("quantidade")->notNull();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
    }

    /**
     * Itens do carrinho, na ordem em que foram incluídos ([] se vazio), ou null se deu erro.
     */
    public function getByChave($chave) {
        return $this->getModelsBySql("SELECT * FROM carrinho WHERE chave = :chave ORDER BY id", [":chave" => (string) $chave]);
    }

    /**
     * O item da variação no carrinho, ou null (confira isErro).
     */
    public function getByChaveVariacao($chave, $idVariacao) {
        $sql = "SELECT * FROM carrinho WHERE chave = :chave AND id_variacao = :id_variacao";
        return $this->getModelBySql($sql, [":chave" => (string) $chave, ":id_variacao" => (int) $idVariacao]);
    }

    /**
     * Quantos itens (variações diferentes) o carrinho tem, ou null se deu erro.
     */
    public function contarPorChave($chave) {
        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM carrinho WHERE chave = :chave", [":chave" => (string) $chave]);
        if ($linha === null) {
            return null;
        }
        return (int) $linha["total"];
    }

    /**
     * Soma unidades ao item numa só instrução, só se o resultado não passar de $maximo (duas inclusões ao mesmo tempo não
     * furam o estoque). Retorna true se somou, false se passaria do máximo, ou null se deu erro.
     */
    public function somarQuantidade($item, $quantidade, $maximo) {
        $sql = "UPDATE carrinho SET quantidade = quantidade + :quantidade WHERE id = :id AND quantidade + :quantidade_limite <= :maximo";
        $query = new Query();
        $linhas = $query->executeUpdate($sql, [
            ":quantidade" => (int) $quantidade,
            ":quantidade_limite" => (int) $quantidade,
            ":maximo" => (int) $maximo,
            ":id" => (int) $item->getId()
        ]);
        if ($linhas === null) {
            return null;
        }
        return $linhas > 0;
    }

    /**
     * Retira a variação do carrinho; sem o item, não faz nada. Retorna false só se deu erro.
     */
    public function removerItem($chave, $idVariacao) {
        $query = new Query();
        return $query->executeSql("DELETE FROM carrinho WHERE chave = :chave AND id_variacao = :id_variacao", [
            ":chave" => (string) $chave,
            ":id_variacao" => (int) $idVariacao
        ]);
    }

    /**
     * Retira do carrinho as variações informadas (as que viraram pedido); o resto do carrinho fica. false só se deu erro.
     */
    public function removerItens($chave, $idsVariacao) {
        if (empty($idsVariacao)) {
            return true;
        }
        $parametros = $this->getParametrosIds($idsVariacao);
        $sql = "DELETE FROM carrinho WHERE chave = :chave AND id_variacao IN (" . implode(", ", array_keys($parametros)) . ")";
        $parametros[":chave"] = (string) $chave;
        $query = new Query();
        return $query->executeSql($sql, $parametros);
    }

    /**
     * Preenche a variação de cada item, com produto (imagens e preço), cor e tamanho. Devolve null se a lista veio null
     * ou se deu erro no banco.
     */
    public function carregarRelacionamentos($itens) {
        if ($itens === null) {
            return null;
        }
        if (empty($itens)) {
            return $itens;
        }

        $ids = [];
        foreach ($itens as $item) {
            $ids[] = (int) $item->getIdVariacao();
        }
        $persistenciaProduto = new PersistenciaProduto();
        $produtos = $persistenciaProduto->carregarRelacionamentos($persistenciaProduto->getByVariacoes($ids));
        if ($produtos === null) {
            return null;
        }

        $variacoes = [];
        foreach ($produtos as $produto) {
            foreach ($produto->getVariacoes() as $variacao) {
                $variacoes[(int) $variacao->getId()] = $variacao;
            }
        }
        foreach ($itens as $item) {
            $item->setVariacao(null);
            if (isset($variacoes[(int) $item->getIdVariacao()])) {
                $item->setVariacao($variacoes[(int) $item->getIdVariacao()]);
            }
        }
        return $itens;
    }

}
