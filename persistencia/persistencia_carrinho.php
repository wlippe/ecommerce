<?php

namespace Persistencia;

use Model\ModelCarrinho;
use Utils\Query;

/**
 * Persistência dos itens do carrinho (uma linha por variação). O dono é a chave do cookie (texto, visitante) ou o id do usuário
 * (inteiro, cliente logado): os métodos aceitam qualquer um dos dois em $dono.
 * @author Walter Felipe Bachmann
 * @since 07/11/2026
 */
class PersistenciaCarrinho extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelCarrinho::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "carrinho";
    }

    /** Liga cada coluna da tabela à propriedade do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("chave");
        $this->addColuna("id_usuario", "idUsuario")->foreignKey();
        $this->addColuna("id_variacao", "idVariacao")->notNull()->foreignKey();
        $this->addColuna("quantidade")->notNull();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
    }

    /**
     * Itens do carrinho do dono, na ordem em que foram incluídos ([] se vazio), ou null se deu erro.
     */
    public function getByDono($dono) {
        return $this->getModelsBySql("SELECT * FROM carrinho WHERE " . $this->getCondicaoDono($dono) . " ORDER BY id", [":dono" => $this->getValorDono($dono)]);
    }

    /**
     * O item da variação no carrinho do dono, ou null (confira isErro).
     */
    public function getByDonoVariacao($dono, $idVariacao) {
        $sql = "SELECT * FROM carrinho WHERE " . $this->getCondicaoDono($dono) . " AND id_variacao = :id_variacao";
        return $this->getModelBySql($sql, [":dono" => $this->getValorDono($dono), ":id_variacao" => (int) $idVariacao]);
    }

    /**
     * Quantos itens (variações diferentes) o carrinho do dono tem, ou null se deu erro.
     */
    public function contarPorDono($dono) {
        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM carrinho WHERE " . $this->getCondicaoDono($dono), [":dono" => $this->getValorDono($dono)]);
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
     * Retira a variação do carrinho do dono; sem o item, não faz nada. Retorna false só se deu erro.
     */
    public function removerItem($dono, $idVariacao) {
        $query = new Query();
        return $query->executeSql("DELETE FROM carrinho WHERE " . $this->getCondicaoDono($dono) . " AND id_variacao = :id_variacao", [
            ":dono" => $this->getValorDono($dono),
            ":id_variacao" => (int) $idVariacao
        ]);
    }

    /**
     * Retira do carrinho do dono as variações informadas (as que viraram pedido); o resto do carrinho fica. false só se deu erro.
     */
    public function removerItens($dono, $idsVariacao) {
        if (empty($idsVariacao)) {
            return true;
        }
        $parametros = $this->getParametrosIds($idsVariacao);
        $sql = "DELETE FROM carrinho WHERE " . $this->getCondicaoDono($dono) . " AND id_variacao IN (" . implode(", ", array_keys($parametros)) . ")";
        $parametros[":dono"] = $this->getValorDono($dono);
        $query = new Query();
        return $query->executeSql($sql, $parametros);
    }

    /**
     * Apaga todos os itens do carrinho do dono (o do cookie, depois de passar para a conta). false só se deu erro.
     */
    public function removerPorDono($dono) {
        $query = new Query();
        return $query->executeSql("DELETE FROM carrinho WHERE " . $this->getCondicaoDono($dono), [":dono" => $this->getValorDono($dono)]);
    }

    /**
     * Inteiro é o id do usuário (carrinho da conta); texto é a chave do cookie (carrinho do visitante).
     */
    private function getCondicaoDono($dono) {
        if (is_int($dono)) {
            return "id_usuario = :dono";
        }
        return "chave = :dono";
    }

    /** Valor da coluna do dono da sacola (conta ou visitante). */
    private function getValorDono($dono) {
        if (is_int($dono)) {
            return $dono;
        }
        return (string) $dono;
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
